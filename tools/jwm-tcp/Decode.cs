using System;
using System.Globalization;
using System.IO;
using Jwm.Device.Lib2;

internal static class Decode
{
    private static int Main()
    {
        using (var buffer = new MemoryStream())
        {
            Console.OpenStandardInput().CopyTo(buffer);
            byte[] frame = buffer.ToArray();
            var device = new WmDevice();
            var records = device.parseData(frame, frame.Length);
            byte[] reply = device.ResponseBytes;
            switch (device.Devicetype)
            {
                case DeviceType.TIMING:
                    var readerTimeZone = TimeZoneInfo.FindSystemTimeZoneById(
                        Environment.GetEnvironmentVariable("JWM_DEVICE_TIMEZONE"));
                    reply = device.getResponeTime(TimeZoneInfo.ConvertTimeFromUtc(DateTime.UtcNow, readerTimeZone));
                    break;
                case DeviceType.HEARTBEAT:
                case DeviceType.WMZG:
                    break;
                default:
                    Console.Error.WriteLine("Unsupported JWM frame type: {0}", device.Devicetype);
                    return 2;
            }

            if (reply == null || reply.Length == 0)
            {
                Console.Error.WriteLine("Missing reply for JWM frame type: {0}", device.Devicetype);
                return 2;
            }

            Console.WriteLine(device.ReaderNumber ?? "");
            Console.WriteLine(BitConverter.ToString(reply).Replace("-", ""));
            if (records == null || device.Devicetype != DeviceType.WMZG)
            {
                return 0;
            }
            foreach (object item in records)
            {
                var record = (WMZGRecord)item;
                string kind;
                switch (record.Recordtype)
                {
                    case RecordType.Normal:
                    case RecordType.GPSCheckPoint:
                        kind = "checkpoint";
                        break;
                    case RecordType.GPSTrail:
                    case RecordType.GPSPosition:
                        kind = "position";
                        break;
                    case RecordType.ManuAlarm:
                        kind = "sos";
                        break;
                    default:
                        continue;
                }

                bool hasFix = record.Satellites > 0 &&
                    Math.Abs(record.Latitude) <= 90 && Math.Abs(record.Longitude) <= 180 &&
                    (record.Latitude != 0 || record.Longitude != 0);

                if (kind == "position" && !hasFix)
                {
                    continue;
                }

                Console.WriteLine(string.Join("\t", kind, record.GuardID,
                    kind == "checkpoint" ? record.AddressID : "",
                    record.ReadTime.ToString("yyyy-MM-ddTHH:mm:ss", CultureInfo.InvariantCulture),
                    hasFix ? record.Latitude.ToString("R", CultureInfo.InvariantCulture) : "",
                    hasFix ? record.Longitude.ToString("R", CultureInfo.InvariantCulture) : ""));
            }
            return 0;
        }
    }
}
