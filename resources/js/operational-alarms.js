const sosAudioByUser = new Map();
const audioReady = 'Alarm audio ready';
const audioNeedsClick = 'Click Enable alarm audio to start sound.';

export function operationalAlarms(open, tenantId, userId) {
    let connection;
    let subscription;
    let inboxSubscription;
    let observer;
    let root;
    let audio;
    const sos = sosAudioByUser.get(userId) ?? { audio: null, enabled: false, lastPlayedAt: 0, playing: false };
    sosAudioByUser.set(userId, sos);
    const played = new Set();
    const seenNotices = new Set();
    let pollTimer;
    let noticeTimer;
    let playback = Promise.resolve();
    const settingsKey = 'guardcore-notification-preferences:' + userId;
    let preferences = {};
    try {
        preferences = JSON.parse(localStorage.getItem(settingsKey) || '{}') ?? {};
    } catch {
        // The browser may restrict local storage.
    }

    async function playSos(volume) {
        sos.audio ??= new Audio(root.dataset.sosAudioUrl);
        sos.audio.volume = Math.max(0.5, volume);
        sos.audio.currentTime = 0;
        await sos.audio.play();
    }

    async function play(volume = 0.25, urgent = false) {
        if (!audio || audio.state !== 'running') return false;

        const tone = audio.createOscillator();
        const gain = audio.createGain();
        const start = audio.currentTime;
        tone.type = 'triangle';
        tone.frequency.setValueAtTime(680, start);
        tone.frequency.setValueAtTime(880, start + 0.28);
        gain.gain.setValueAtTime(0, start);
        gain.gain.linearRampToValueAtTime(volume, start + 0.04);
        gain.gain.setValueAtTime(0, start + 0.22);
        gain.gain.linearRampToValueAtTime(volume, start + 0.31);
        gain.gain.linearRampToValueAtTime(0, start + 0.55);
        tone.connect(gain).connect(audio.destination);
        if (urgent) {
            tone.frequency.setValueAtTime(1040, start + 0.56);
            gain.gain.linearRampToValueAtTime(volume, start + 0.60);
            gain.gain.linearRampToValueAtTime(0, start + 0.86);
        }
        tone.start(start);
        tone.stop(start + (urgent ? 0.87 : 0.56));
        await new Promise(resolve => tone.addEventListener('ended', resolve, { once: true }));
        return true;
    }

    return {
        open,
        minimized: false,
        audioState: sos.enabled ? audioReady : audioNeedsClick,
        enablingAudio: false,
        volume: preferences.volume ?? 25,
        routineToasts: preferences.routineToasts ?? true,
        notice: null,
        init() {
            root = this.$el;
            let refreshedAt = 0;
            const refresh = () => {
                refreshedAt = Date.now();
                window.dispatchEvent(new CustomEvent('notification-stream-changed'));
                return this.$wire.$refresh().then(() => this.playPendingAlarms()).catch(() => {});
            };
            const savePreferences = () => {
                try {
                    localStorage.setItem(settingsKey, JSON.stringify({ volume: this.volume, routineToasts: this.routineToasts }));
                } catch {
                    // Preferences stay available for the current page.
                }
            };
            this.$watch('volume', savePreferences);
            this.$watch('routineToasts', savePreferences);
            this.updateNotice(false);
            this.connect = () => {
                if (window.Echo && !inboxSubscription) {
                    connection = window.Echo;
                    inboxSubscription = connection.private('user.' + userId)
                        .listen('.notification-inbox.changed', refresh).subscribed(refresh);
                }
                if (window.Echo && tenantId && !subscription) {
                    subscription = connection.private('tenant.' + tenantId + '.dispatch')
                        .listen('.operational-alerts.changed', refresh)
                        .listen('.sos.raised', ({ id }) => {
                            if (Number.isSafeInteger(id) && id > 0) this.playPendingAlarms('sos-' + id);
                            refresh();
                        }).subscribed(refresh);
                }
            };
            window.addEventListener('guardcore-echo-connected', this.connect);
            window.addEventListener('online', refresh);
            this.removeOnlineListener = () => window.removeEventListener('online', refresh);
            this.connect();
            this.playPendingAlarms();
            let previousAlarmCount = Number(root.dataset.criticalCount);
            observer = new MutationObserver(() => {
                const alarmCount = Number(root.dataset.criticalCount);
                if (alarmCount > previousAlarmCount) this.minimized = false;
                previousAlarmCount = alarmCount;
                this.playPendingAlarms();
                this.updateNotice();
            });
            observer.observe(root, { attributes: true, attributeFilter: ['data-alarm-ids', 'data-sos-alarm-ids', 'data-critical-count', 'data-routine-notice'] });
            pollTimer = setInterval(() => {
                if (document.hidden && !sos.enabled) return;
                const connected = connection?.connector.pusher.connection.state === 'connected'
                    && inboxSubscription?.subscription?.subscribed
                    && (!tenantId || subscription?.subscription?.subscribed);
                if (Date.now() - refreshedAt >= (connected && !sos.enabled ? 60000 : 15000)) {
                    refresh();
                } else {
                    this.playPendingAlarms();
                }
            }, 15000);
        },
        destroy() {
            observer?.disconnect();
            clearInterval(pollTimer);
            clearTimeout(noticeTimer);
            window.removeEventListener('guardcore-echo-connected', this.connect);
            this.removeOnlineListener();
            inboxSubscription?.stopListening('.notification-inbox.changed');
            subscription?.stopListening('.operational-alerts.changed');
            subscription?.stopListening('.sos.raised');
            audio?.close();
            sos.audio?.pause();
        },
        updateNotice(show = true) {
            const notice = JSON.parse(root?.dataset.routineNotice || 'null');
            if (!notice || seenNotices.has(notice.id)) return;
            seenNotices.add(notice.id);
            if (!show || !this.routineToasts) return;
            this.notice = notice;
            clearTimeout(noticeTimer);
            noticeTimer = setTimeout(() => { this.notice = null; }, 8000);
        },
        minimizePanel() {
            this.minimized = true;
            this.$nextTick(() => this.$refs.criticalIndicator?.focus());
        },
        restorePanel() {
            this.minimized = false;
            this.$nextTick(() => this.$refs.heading?.focus());
        },
        async enableAudio() {
            if (this.enablingAudio) return;
            this.enablingAudio = true;
            const volume = this.volume / 100;
            const resume = async () => {
                const AudioContextClass = window.AudioContext ?? window.webkitAudioContext;
                if (!AudioContextClass) return;
                audio ??= new AudioContextClass();
                await audio.resume();
            };
            const media = playSos(volume).then(() => {
                sos.enabled = true;
                sos.lastPlayedAt = Date.now();
                this.audioState = audioReady;
            }, error => {
                sos.enabled = false;
                throw error;
            });
            // Start both audio paths within the original click.
            const tone = resume().catch(error => error);
            try {
                const [mediaResult] = await Promise.allSettled([media]);
                if (mediaResult.status === 'fulfilled') return;

                let timeout;
                const toneError = await Promise.race([tone, new Promise(resolve => { timeout = setTimeout(resolve, 1500); })]);
                clearTimeout(timeout);
                if (await play(volume, true)) {
                    this.audioState = audioReady;
                } else {
                    const blocked = [mediaResult.reason, toneError].some(error => error?.name === 'NotAllowedError');
                    this.audioState = blocked ? 'Browser blocked alarm audio. Click Enable alarm audio to retry.' : 'Alarm sound could not play. Click Enable alarm audio to retry.';
                }
            } finally {
                this.enablingAudio = false;
            }
        },
        async previewAudio() {
            if (this.previewing) return;
            this.previewing = true;
            try {
                playback = playback.then(() => sos.enabled ? playSos(this.volume / 100) : play(this.volume / 100))
                    .catch(() => { this.audioState = 'Alarm preview could not play.'; });
                await playback;
            } finally {
                this.previewing = false;
            }
        },
        async ringOpenSos(hasNewSos) {
            const openSos = root?.dataset.sosAlarmIds?.split(',').some(Boolean);
            if (!sos.enabled || sos.playing) return false;
            if (!hasNewSos && (!openSos || !sos.audio.paused || Date.now() - sos.lastPlayedAt < 15000)) return false;

            sos.playing = true;
            try {
                await playSos(this.volume / 100);
                sos.lastPlayedAt = Date.now();
                return true;
            } catch {
                sos.enabled = false;
                if (audio?.state !== 'running') this.audioState = 'Alarm audio stopped. Click Enable alarm audio to retry.';
                return false;
            } finally {
                sos.playing = false;
            }
        },
        async playPendingAlarms(newSosId = null) {
            if (this.enablingAudio || (!sos.enabled && audio?.state !== 'running')) return;

            const playOnce = async () => {
                const ids = new Set((root?.dataset.alarmIds ?? '').split(',').filter(Boolean));
                if (newSosId) ids.add(newSosId);
                const fresh = [...ids].filter(id => {
                    if (played.has(id)) return false;
                    try {
                        return !localStorage.getItem('guardcore-alarm:' + userId + ':' + id);
                    } catch {
                        return true;
                    }
                });
                const urgent = fresh.filter(id => id.startsWith('sos-'));
                const routine = fresh.filter(id => !id.startsWith('sos-'));
                const sounded = [];
                const rangSos = await this.ringOpenSos(urgent.length > 0);
                if (urgent.length && (rangSos || await play(this.volume / 100, true))) sounded.push(...urgent);
                if (routine.length && await play(this.volume / 100)) sounded.push(...routine);

                if (sounded.length) {
                    for (const id of sounded) {
                        played.add(id);
                        try {
                            localStorage.setItem('guardcore-alarm:' + userId + ':' + id, '1');
                        } catch {
                            // Some browser profiles disallow persistent storage.
                        }
                    }
                } else if (!sos.enabled && audio?.state !== 'running' && this.audioState === audioReady) {
                    this.audioState = audioNeedsClick;
                }
            };
            const playAcrossTabs = () => navigator.locks
                ? navigator.locks.request('guardcore-alarm-audio:' + userId, playOnce)
                : playOnce();
            playback = playback.then(playAcrossTabs).catch(() => { this.audioState = 'Audio unavailable'; });
            await playback;
        },
    };
}
