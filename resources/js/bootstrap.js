/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * Live updates: the layout sets window.OLYM_LIVE only when a real broadcaster is
 * configured. Without it (or if the socket is down) pages poll instead.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const live = window.OLYM_LIVE;
if (live && live.key) {
    window.Pusher = Pusher;
    const secure = (live.scheme ?? location.protocol.replace(':', '')) === 'https';
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: live.key,
        wsHost: live.host || location.hostname,
        wsPort: live.port || (secure ? 443 : 80),
        wssPort: live.port || 443,
        forceTLS: secure,
        enabledTransports: ['ws', 'wss'],
    });
}

window.olymLiveConnected = () => {
    const state = window.Echo?.connector?.pusher?.connection?.state;
    return state === 'connected';
};
