import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * Laravel Echo - Real-time event broadcasting
 *
 * Reads runtime config injected by <x-reverb-config /> (window.__FRICTION_REVERB__)
 * and auto-detects host, port, and ws/wss scheme from window.location so the same
 * Docker build works seamlessly on localhost, LAN, Tailscale, EC2 IP, or HTTPS domains.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

const runtimeConfig = window.__FRICTION_REVERB__ || {};
const reverbKey = runtimeConfig.key || import.meta.env.VITE_REVERB_APP_KEY;
const reverbEnabled = runtimeConfig.enabled !== false && Boolean(reverbKey);

if (reverbEnabled) {
    try {
        const isHttps = runtimeConfig.scheme
            ? runtimeConfig.scheme === 'https'
            : window.location.protocol === 'https:';

        const wsHost = runtimeConfig.host || window.location.hostname;
        const defaultPort = isHttps ? 443 : 80;
        const pagePort = window.location.port ? Number(window.location.port) : defaultPort;
        const wsPort = runtimeConfig.port ? Number(runtimeConfig.port) : pagePort;

        window.Echo = new Echo({
            broadcaster: 'reverb',
            key: reverbKey,
            wsHost,
            wsPort,
            wssPort: wsPort,
            forceTLS: isHttps,
            enabledTransports: ['ws', 'wss'],
        });
    } catch (error) {
        console.warn('[Friction] Failed to initialize real-time Echo client; falling back to polling.', error);
    }
}
