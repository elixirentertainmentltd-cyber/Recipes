const header = document.querySelector('.site-header');
const progress = document.querySelector('.scroll-progress');
const toggle = document.querySelector('.menu-toggle');
const nav = document.querySelector('#site-nav');
function onScroll() {
  if (!progress) return;
  const height = document.documentElement.scrollHeight - window.innerHeight;
  progress.style.setProperty('--scroll-progress', height > 0 ? Math.min(100, Math.max(0, window.scrollY / height * 100)).toFixed(2) : '0');
}
onScroll();
window.addEventListener('scroll', onScroll, { passive: true });
window.addEventListener('resize', onScroll);
if (toggle && nav) {
  document.documentElement.classList.add('js-nav');
  toggle.hidden = false;
  const mobile = window.matchMedia('(max-width: 800px)');
  function setOpen(open, focusToggle = false) {
    toggle.setAttribute('aria-expanded', String(open));
    nav.classList.toggle('open', open);
    document.body.classList.toggle('menu-open', open && mobile.matches);
    if (focusToggle) toggle.focus();
  }
  toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
  nav.addEventListener('click', (event) => { if (event.target.closest('a')) setOpen(false); });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && nav.classList.contains('open')) setOpen(false, true);
  });
  document.addEventListener('click', (event) => { if (!header.contains(event.target)) setOpen(false); });
  header.addEventListener('focusout', (event) => { if (!header.contains(event.relatedTarget)) setOpen(false); });
  mobile.addEventListener('change', () => setOpen(false));
}
const printButton = document.querySelector('.print-recipe');
if (printButton) {
  printButton.hidden = false;
  printButton.addEventListener('click', () => window.print());
}

// These cooking tools keep no allergy choices or ingredient selections on a server.
const guide = document.querySelector('.ingredients-card');
if (guide) {
  const controls = guide.querySelector('.checklist-tools');
  const status = guide.querySelector('[data-ingredient-status]');
  const choices = [...guide.querySelectorAll('input[type=checkbox]')];
  if (controls && status && choices.length) {
    const reset = controls.querySelector('.ingredient-reset');
    const copy = controls.querySelector('.ingredient-copy');
    const refresh = () => {
      status.textContent = `${choices.filter(box => box.checked).length} of ${choices.length} checked`;
    };
    controls.hidden = false;
    reset.hidden = false;
    guide.addEventListener('change', refresh);
    reset.addEventListener('click', () => {
      choices.forEach(box => { box.checked = false; });
      refresh();
    });
    if (navigator.clipboard?.writeText) {
      copy.hidden = false;
      copy.addEventListener('click', async () => {
        const lines = [...guide.querySelectorAll('li')].map(li => li.textContent.trim()).filter(Boolean);
        try {
          await navigator.clipboard.writeText(lines.join('\n'));
          status.textContent = 'Ingredient list copied.';
        } catch (_) {
          status.textContent = 'Could not copy. You can still select and copy the list.';
        }
      });
    }
    refresh();
  }
}

const cook = document.querySelector('[data-cook-mode]');
const method = document.querySelector('.method-card');
const stepList = method?.querySelector('ol');
if (cook && stepList && stepList.children.length) {
  const controls = method.querySelector('.cook-controls');
  const status = method.querySelector('[data-cook-status]');
  const previous = method.querySelector('[data-cook-prev]');
  const next = method.querySelector('[data-cook-next]');
  const exit = method.querySelector('[data-cook-exit]');
  const steps = [...stepList.children];
  let active = false;
  let step = 0;
  function render() {
    cook.setAttribute('aria-pressed', String(active));
    controls.hidden = !active;
    steps.forEach((li, i) => { li.hidden = active && i !== step; });
    previous.disabled = step === 0;
    next.disabled = step === steps.length - 1;
    if (active) status.textContent = `Step ${step + 1} of ${steps.length}`;
  }
  function toggleCook(on) {
    active = on;
    render();
    if (!on) { cook.focus(); return; }
    const heading = method.querySelector('h2');
    heading.setAttribute('tabindex', '-1');
    heading.focus();
  }
  cook.hidden = false;
  cook.addEventListener('click', () => toggleCook(!active));
  previous.addEventListener('click', () => {
    if (step > 0) { step--; render(); if (previous.disabled) next.focus(); }
  });
  next.addEventListener('click', () => {
    if (step < steps.length - 1) { step++; render(); if (next.disabled) previous.focus(); }
  });
  exit.addEventListener('click', () => toggleCook(false));
  render();
}

const allergyOptions = document.getElementById('allergy-filters');
const filterDrawer = document.getElementById('finder-drawer');
function openRequestedFilters() {
  const current = window.location.hash;
  if (current === '#recipe-results') {
    const results = document.getElementById('recipe-results');
    if (results) {
      results.focus({ preventScroll: true });
      requestAnimationFrame(() => results.scrollIntoView({ block: 'start', behavior: 'instant' }));
    }
    return;
  }
  if (!['#allergy-filters', '#ingredient-entry', '#finder-drawer'].includes(current)) return;
  if (filterDrawer) filterDrawer.open = true;
  if (allergyOptions && current !== '#finder-drawer') allergyOptions.open = true;
  const target = document.getElementById(current.slice(1));
  if (target) target.scrollIntoView({ block: 'start' });
  if (current === '#ingredient-entry' && target) target.focus({ preventScroll: true });
}
openRequestedFilters();
window.addEventListener('hashchange', openRequestedFilters);

// A search Enter submits Find; an ingredient Enter always submits Add, not a meal shortcut.
const finder = document.getElementById('recipe-finder');
if (finder) {
  document.addEventListener('keydown', (event) => {
    if (event.target.form !== finder) return;
    if (event.key !== 'Enter' || event.isComposing || event.defaultPrevented) return;
    const action = event.target.id === 'ingredient-entry' ? 'add' : (event.target.matches('[data-finder-search]') ? 'find' : '');
    const button = action && finder.querySelector('button:not([hidden])[value="' + action + '"]');
    if (button && typeof finder.requestSubmit === 'function') {
      event.preventDefault();
      finder.requestSubmit(button);
    }
  });
}

// Favourites belong to this browser. Never store searches, reviews or filter choices.
(() => {
  const open = document.querySelector('[data-box-open]');
  const dialog = document.querySelector('.recipe-box');
  if (!open || !dialog?.showModal) return;
  const key = 'ybb-favourites-v1';
  const feedback = document.querySelector('.save-feedback');
  const buttons = document.querySelectorAll('[data-save]');
  let timer;
  function read() {
    try {
      const entries = JSON.parse(localStorage.getItem(key) || '[]');
      return new Map(entries.filter(row => Array.isArray(row) && typeof row[0] === 'string'
        && /^\/recipe\/[a-z0-9-]+$/.test(row[0]) && typeof row[1] === 'string'));
    } catch { return new Map(); }
  }
  function refresh() {
    const entries = read();
    open.querySelector('span').textContent = entries.size || '';
    buttons.forEach(button => {
      const saved = entries.has(button.dataset.save);
      button.hidden = false;
      button.setAttribute('aria-pressed',String(saved));
      button.querySelector('span').textContent = saved ? 'Saved' : 'Save';
    });
    const list = dialog.querySelector('ul');
    list.replaceChildren();
    dialog.querySelector('[data-empty]').hidden = entries.size !== 0;
    for (const [url,title] of [...entries].reverse()) {
      const li = document.createElement('li');
      const link = document.createElement('a');
      link.href = url;
      link.textContent = title;
      const remove = document.createElement('button');
      remove.textContent = 'Remove';
      remove.setAttribute('aria-label', 'Remove ' + title + ' from favourites');
      remove.onclick = () => {
        update(url, title, false);
        (list.querySelector('button') || dialog.querySelector('button')).focus();
      };
      li.append(link,remove);
      list.append(li);
    }
  }
  function update(url,title,save) {
    const entries = read();
    if (save) entries.set(url,title);
    else entries.delete(url);
    try {
      localStorage.setItem(key,JSON.stringify([...entries]));
      feedback.textContent = save ? 'Saved to favourites' : 'Removed from favourites';
      refresh();
    } catch { feedback.textContent = 'Your browser could not save this change.'; }
    clearTimeout(timer);
    timer = setTimeout(() => feedback.textContent = '',2200);
  }
  buttons.forEach(button=>button.onclick=()=>{
    update(button.dataset.save,button.dataset.title,button.getAttribute('aria-pressed')!=='true');
  });
  open.hidden = false;
  open.onclick = () => {
    refresh();
    dialog.showModal();
  };
  dialog.addEventListener('close',()=>{
    if (toggle && !nav.classList.contains('open') && matchMedia('(max-width:800px)').matches) toggle.focus();
  });
  addEventListener('storage',refresh);
  addEventListener('pageshow',refresh);
  refresh();
})();

// Protect unfinished edits when using the search or moving between pages.
const editor = document.querySelector('.recipe-form');
if (editor) {
  const warn = event => {
    event.preventDefault();
    event.returnValue = true;
  };
  editor.addEventListener('input', () => window.addEventListener('beforeunload', warn));
  editor.addEventListener('submit', () => window.removeEventListener('beforeunload', warn));
}
