import { defineStore } from 'pinia';

let csrf = document.querySelector('meta[name=csrf-token]')?.content;
let sessionEstablished = false;
export async function call(path, method = 'GET', data) {
    const headers = {Accept: 'application/json', 'X-CSRF-TOKEN': csrf || ''};
    if (data && !(data instanceof FormData)) headers['Content-Type'] = 'application/json';
    let response;
    try {
        response = await fetch('/guru/' + path, {
            method, headers, credentials:'same-origin', body: data instanceof FormData ? data : data ? JSON.stringify(data) : undefined,
        });
    } catch {
        throw new Error('Tidak dapat menghubungi server. Periksa koneksi internet lalu coba lagi.');
    }
    if (!response.ok) {
        const body = await response.json().catch(() => ({}));
        const detail = Object.values(body.errors || {}).flat().join(' ');
        if (response.status === 401) {
            if (sessionEstablished) {
                window.dispatchEvent(new CustomEvent('guru:session-expired', {detail:{path}}));
            }
            sessionEstablished = false;
        }
        const error = new Error(response.status === 419
            ? 'Sesi keamanan halaman kedaluwarsa. Muat ulang halaman, lalu coba lagi.'
            : response.status === 401
                ? 'Sesi login berakhir. Masuk kembali untuk melanjutkan.'
                : detail || body.message || 'Permintaan gagal (' + response.status + ').');
        error.status = response.status;
        throw error;
    }
    if (response.status === 204) return null;
    const content = response.headers.get('content-disposition');
    if (content?.includes('attachment')) {
        const url = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = url;
        link.download = content.match(/filename="?([^";]+)/)?.[1] || 'akidah-server.json';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 30000);
        return null;
    }
    const payload = await response.json();
    if (payload.csrf) csrf = payload.csrf;
    return payload;
}

export const useGuru = defineStore('guru', {
    state: () => ({user: null, options: {}, dashboard: null}),
    actions: {
        async start() {
            this.options = await call('options');
            this.user = this.options.user;
            sessionEstablished = Boolean(this.user);
        },
        async loadDashboard() {
            this.dashboard = await call('dashboard');
        },
        async login(values) {
            await call('login-context');
            sessionEstablished = false;
            const result = await call('login', 'POST', values);
            this.user = result.user;
            sessionEstablished = Boolean(this.user);
            await this.start();
        },
        async logout() {
            await call('logout', 'POST');
            this.$reset();
            sessionEstablished = false;
        },
    },
});
