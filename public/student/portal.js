(() => {
    const form = document.getElementById('assessment-form');
    if (!form) return;
    const button = document.getElementById('submit-assessment');
    const status = document.getElementById('save-state');
    const fields = [...form.querySelectorAll('[data-question]')];
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const storageKey = form.dataset.draftKey;
    let revision = Number(form.dataset.revision);
    let timer, request;
    let dirty = false;
    let submitting = false;
    let stopped = false;

    function readAnswers() {
        const answers = {};
        for (const field of fields) {
            const type = field.dataset.type;
            const id = field.dataset.question;
            if (type === 'multiple' || type === 'boolean') {
                const checked = field.querySelector('input:checked');
                if (checked) answers[id] = type === 'boolean' ? checked.value === '1' : Number(checked.value);
            } else if (type === 'match') {
                answers[id] = [...field.querySelectorAll('select')].map(input => input.value === '' ? null : Number(input.value));
            } else {
                answers[id] = field.querySelector('input,textarea').value;
            }
        }
        return answers;
    }

    function remember() {
        try { sessionStorage.setItem(storageKey, JSON.stringify({revision,answers:readAnswers()})); }
        catch { /* Answers remain on the open page. */ }
    }

    function forget() {
        try { sessionStorage.removeItem(storageKey); } catch { /* Storage may be unavailable. */ }
    }

    function restore() {
        let draft;
        try { draft = JSON.parse(sessionStorage.getItem(storageKey)); } catch { return; }
        if (draft?.revision !== revision || !draft.answers) return;
        for (const field of fields) {
            const value = draft.answers[field.dataset.question];
            if (value === undefined) continue;
            const type = field.dataset.type;
            if (type === 'multiple' || type === 'boolean') {
                field.querySelectorAll('input').forEach(input => { input.checked = input.value === String(Number(value)); });
            } else if (type === 'match') {
                field.querySelectorAll('select').forEach((input,index) => { input.value = value[index] ?? ''; });
            } else {
                field.querySelector('input,textarea').value = value;
            }
        }
        dirty = true;
    }

    async function send(submit) {
        const answers = readAnswers();
        dirty = false;
        status.textContent = submit ? 'Mengumpulkan jawaban…' : 'Menyimpan draf…';
        try {
            const response = await fetch(form.dataset.url,{
                method:'POST', headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':token},
                body:JSON.stringify({answers,revision,submit}),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                stopped = [401,403,404,409,419].includes(response.status);
                const detail = Object.values(result.errors || {}).flat()[0] || result.message;
                throw new Error(response.status === 419 ? 'Sesi berakhir. Masuk lagi untuk melanjutkan.' : detail || 'Penyimpanan gagal. Coba lagi.');
            }
            if (result.submitted) {
                stopped = true;
                forget();
                window.location.assign(form.dataset.home);
                return;
            }
            revision = result.revision;
            if (dirty) remember(); else forget();
            status.textContent = dirty ? 'Ada perubahan yang belum tersimpan.' : 'Draf tersimpan di server.';
        } catch (error) {
            dirty = true;
            remember();
            status.textContent = error instanceof TypeError
                ? 'Koneksi terputus. Biarkan tab ini terbuka hingga jawaban tersimpan.'
                : error.message;
        }
    }

    function autosave() {
        if (!dirty || stopped || submitting || request) return;
        request = send(false).finally(() => { request = null; });
    }

    form.addEventListener('input', () => {
        dirty = true;
        remember();
        if (!stopped) status.textContent = 'Ada perubahan yang belum tersimpan.';
        clearTimeout(timer);
        timer = setTimeout(autosave,650);
    });
    window.addEventListener('online',autosave);
    setInterval(autosave,15000);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (stopped || submitting || !confirm('Kumpulkan jawaban sekarang?')) return;
        submitting = true;
        button.disabled = true;
        if (request) await request;
        if (!stopped) await send(true);
        submitting = false;
        button.disabled = stopped;
    });
    restore();
    button.disabled = false;
    autosave();
})();
