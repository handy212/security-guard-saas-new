#!/usr/bin/env python3
"""Receive WM5000ZG checkpoint frames and deliver them to Laravel."""

import asyncio
from contextlib import closing
from datetime import datetime, timezone
import hashlib
import ipaddress
import json
import logging
import os
import re
import sqlite3
import subprocess
import sys
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener
from zoneinfo import ZoneInfo


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, request, fd, code, message, headers, new_url):
        return None


class Gateway:
    def __init__(self):
        self.reader = os.environ["JWM_READER_NUMBER"]
        self.url = os.environ["JWM_INGEST_URL"]
        endpoint = urlsplit(self.url)
        if endpoint.scheme != "https" or not endpoint.hostname or endpoint.username:
            raise ValueError("JWM_INGEST_URL must be an HTTPS endpoint")
        self.token = os.environ["JWM_INGEST_TOKEN"]
        self.timezone = ZoneInfo(os.environ["JWM_DEVICE_TIMEZONE"])
        self.sources = [ipaddress.ip_network(source.strip())
                        for source in os.environ["JWM_ALLOWED_SOURCES"].split(",")]
        self.database = os.environ["JWM_QUEUE_PATH"]
        self.decoder = os.environ["JWM_DECODER_PATH"]
        self.connections = asyncio.Semaphore(8)

        with closing(sqlite3.connect(self.database)) as db, db:
            db.execute("PRAGMA journal_mode=WAL")
            db.execute("""
                CREATE TABLE IF NOT EXISTS events (
                    id TEXT PRIMARY KEY,
                    body TEXT NOT NULL,
                    state TEXT NOT NULL DEFAULT 'pending',
                    available_at INTEGER NOT NULL DEFAULT 0,
                    error TEXT
                )
            """)

    async def handle(self, reader, writer):
        address = ipaddress.ip_address(writer.get_extra_info("peername")[0])
        try:
            if not any(address in network for network in self.sources) or self.connections.locked():
                return

            async with self.connections:
                while True:
                    header = await asyncio.wait_for(reader.readexactly(4), timeout=120)
                    payload_length = int.from_bytes(header[2:4], "little")
                    if header[:2] != b"\xd5\xd5" or not 8 <= payload_length <= 4088:
                        raise ValueError("Unsupported ZG frame header")

                    tail = await asyncio.wait_for(reader.readexactly(payload_length + 4), timeout=10)
                    if not tail.endswith(b"\r\n"):
                        raise ValueError("Unsupported ZG frame trailer")

                    acknowledgement = await asyncio.to_thread(self.persist, header + tail)
                    writer.write(acknowledgement)
                    await writer.drain()
        except (asyncio.IncompleteReadError, asyncio.TimeoutError, ConnectionError):
            pass
        except (ValueError, subprocess.SubprocessError, sqlite3.Error) as error:
            logging.warning("Reader frame rejected before acknowledgement (%s)", type(error).__name__)
        finally:
            writer.close()
            await writer.wait_closed()

    def persist(self, frame):
        result = subprocess.run(
            ["mono", self.decoder], input=frame, capture_output=True, timeout=5,
        )
        if result.returncode == 2:
            diagnostic = result.stderr.decode("ascii", errors="replace").strip()
            if re.fullmatch(r"(?:Unsupported JWM frame type|Missing reply for JWM frame type): [A-Za-z0-9_]+", diagnostic):
                logging.warning("%s", diagnostic)
        result.check_returncode()
        decoded = result.stdout.decode("ascii").splitlines()
        if len(decoded) < 2 or decoded[0] not in ("", self.reader) or (not decoded[0] and len(decoded) > 2):
            raise ValueError("Unexpected reader")
        acknowledgement = bytes.fromhex(decoded[1])
        if not acknowledgement:
            raise ValueError("Missing acknowledgement")

        with closing(sqlite3.connect(self.database)) as db, db:
            for record in decoded[2:]:
                kind, guard, checkpoint, device_time, latitude, longitude = record.split("\t")
                if not all(re.fullmatch(r"[A-Za-z0-9_-]{1,100}", tag) for tag in ((guard, checkpoint) if kind == "checkpoint" else (guard,))):
                    raise ValueError("Invalid tag identity")
                local_time = datetime.fromisoformat(device_time).replace(tzinfo=self.timezone)
                if local_time.utcoffset() != local_time.replace(fold=1).utcoffset():
                    raise ValueError("Ambiguous or nonexistent device time")
                event = {
                    "reader_number": self.reader,
                    "guard_external_id": guard,
                    "occurred_at": local_time.astimezone(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
                }
                if kind == "checkpoint":
                    event["checkpoint_external_id"] = checkpoint
                else:
                    event["type"] = kind
                if latitude and longitude:
                    event["latitude"] = float(latitude)
                    event["longitude"] = float(longitude)
                identity = event
                if kind == "checkpoint":
                    identity = {key: value for key, value in event.items()
                                if key not in ("latitude", "longitude")}
                event_id = hashlib.sha256(json.dumps(identity, sort_keys=True).encode()).hexdigest()
                event["event_id"] = event_id
                db.execute("INSERT OR IGNORE INTO events (id, body) VALUES (?, ?)",
                           (event_id, json.dumps(event)))
        return acknowledgement

    def deliver(self):
        with closing(sqlite3.connect(self.database)) as db:
            row = db.execute("""
                SELECT id, body, available_at FROM events WHERE state = 'pending'
                ORDER BY rowid LIMIT 1
            """).fetchone()
            if row is None or row[2] > time.time():
                return False

            event_id, body, _ = row
            request = Request(self.url, data=body.encode(), headers={
                "Authorization": f"Bearer {self.token}",
                "Accept": "application/json",
                "Content-Type": "application/json",
            })
            try:
                with build_opener(NoRedirect()).open(request, timeout=10):
                    state, error = "delivered", None
            except HTTPError as response:
                state = "review" if response.code in (409, 422) else "pending"
                error = f"HTTP {response.code}"
                if state == "review":
                    try:
                        message = json.loads(response.read(8192)).get("message", "")
                        error = f"{error}: {str(message)[:240]}"
                    except (ValueError, AttributeError, OSError):
                        pass
                response.close()
            except (URLError, TimeoutError, OSError):
                state, error = "pending", "HTTPS transfer failed"

            with db:
                db.execute("UPDATE events SET state = ?, error = ?, available_at = ? WHERE id = ?",
                           (state, error, int(time.time()) + 15, event_id))
            if error:
                logging.warning("Event %s: %s", event_id, error)
            return True

    async def forward(self):
        while True:
            try:
                delivered = await asyncio.to_thread(self.deliver)
            except sqlite3.Error:
                logging.exception("Queue unavailable")
                delivered = False
            await asyncio.sleep(1 if delivered else 2)

    async def run(self):
        server = await asyncio.start_server(
            self.handle, os.environ.get("JWM_BIND", "127.0.0.1"),
            int(os.environ.get("JWM_PORT", "8815")),
        )
        async with server:
            await asyncio.gather(server.serve_forever(), self.forward())


if __name__ == "__main__":
    os.umask(0o077)
    logging.basicConfig(level=logging.INFO)
    gateway = Gateway()
    if sys.argv[1:] == ["--check"]:
        print("Gateway configuration and queue initialized")
    else:
        asyncio.run(gateway.run())
