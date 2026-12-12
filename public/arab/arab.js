/* Papan ketik Arab di layar untuk semua kolom isian teks (Ruang Guru dan Portal Siswa). */
(() => {
  const ROWS = [
    ['ض','ص','ث','ق','ف','غ','ع','ه','خ','ح','ج','د'],
    ['ش','س','ي','ب','ل','ا','ت','ن','م','ك','ط','ذ'],
    ['ئ','ء','ؤ','ر','ى','ة','و','ز','ظ','أ','إ','آ'],
    ['َ','ً','ُ','ٌ','ِ','ٍ','ْ','ّ','ٰ','ـ','،','؟'],
  ];
  const MARK_NAMES = {'َ':'fathah','ً':'fathatain','ُ':'dhammah','ٌ':'dhammatain','ِ':'kasrah','ٍ':'kasratain','ْ':'sukun','ّ':'syaddah','ٰ':'alif khanjariyah'};
  const isField = el => el && !el.readOnly && !el.disabled && (el.tagName === 'TEXTAREA'
    || (el.tagName === 'INPUT' && ['text','search',''].includes((el.getAttribute('type') || '').toLowerCase())));
  let target = null;

  const toggle = document.createElement('button');
  toggle.type = 'button'; toggle.className = 'arab-kb-toggle'; toggle.setAttribute('aria-label','Buka papan ketik Arab');
  toggle.innerHTML = '<b>ع</b> Arab';
  const kb = document.createElement('div');
  kb.className = 'arab-kb'; kb.setAttribute('role','group'); kb.setAttribute('aria-label','Papan ketik Arab');
  const key = (label, value, cls = '', name = '') => {
    const b = document.createElement('button'); b.type = 'button'; b.dataset.value = value; if (cls) b.className = cls;
    b.textContent = MARK_NAMES[value] ? '◌' + value : label; b.setAttribute('aria-label', name || MARK_NAMES[value] || label); return b;
  };
  ROWS.forEach((row, i) => { const r = document.createElement('div'); r.className = 'arab-kb-row';
    row.forEach(ch => r.append(key(ch, ch, i === 3 && MARK_NAMES[ch] ? 'is-mark' : ''))); kb.append(r); });
  const last = document.createElement('div'); last.className = 'arab-kb-row';
  last.append(key('Tutup','close','is-fn','Tutup papan ketik'), key('لا','لا'), key('spasi',' ','is-wide','Spasi'),
    key('↵','\n','is-fn','Baris baru'), key('⌫','back','is-fn','Hapus'));
  kb.append(last);

  const insert = value => {
    if (!target || !document.contains(target)) return;
    const start = target.selectionStart ?? target.value.length, end = target.selectionEnd ?? start;
    if (value === 'back') {
      if (start === end && start > 0) target.setRangeText('', start - 1, start, 'end');
      else target.setRangeText('', start, end, 'end');
    } else {
      if (value === '\n' && target.tagName !== 'TEXTAREA') return;
      const max = target.maxLength > 0 ? target.maxLength : Infinity;
      if (target.value.length - (end - start) + value.length > max) return;
      target.setRangeText(value, start, end, 'end');
    }
    target.dispatchEvent(new Event('input', { bubbles: true }));
  };
  const setOpen = open => {
    kb.classList.toggle('is-open', open); toggle.classList.toggle('is-hidden', open);
    document.body.style.paddingBottom = open ? (kb.offsetHeight + 16) + 'px' : '';
    if (open && target) setTimeout(() => target.scrollIntoView({ block: 'center', behavior: 'smooth' }), 50);
  };
  kb.addEventListener('pointerdown', e => e.preventDefault());
  kb.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.value === 'close') { setOpen(false); return; }
    insert(b.dataset.value); target?.focus({ preventScroll: true });
  });
  toggle.addEventListener('pointerdown', e => e.preventDefault());
  toggle.addEventListener('click', () => { setOpen(true); target?.focus({ preventScroll: true }); });

  document.addEventListener('focusin', e => {
    if (isField(e.target)) {
      target = e.target; if (!target.hasAttribute('dir')) target.setAttribute('dir', 'auto');
      toggle.classList.add('is-visible');
    } else if (!kb.contains(e.target) && e.target !== toggle) {
      toggle.classList.remove('is-visible'); setOpen(false);
    }
  });
  document.addEventListener('focusout', () => setTimeout(() => {
    if (!isField(document.activeElement)) { toggle.classList.remove('is-visible'); setOpen(false); }
  }, 150));
  const mount = () => document.body.append(toggle, kb);
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', mount) : mount();
})();
