(() => {
  'use strict';
  const installUrl = new URL(document.currentScript.src);
  const storageKey = 'tzevaot-language:' + new URL('../', installUrl).pathname;
  const dictionary = new Map();
  const normalize = s => s.trim().replace(/\s+/g, ' ').toLowerCase();
  for (const pair of window.tzevaotLanguagePairs) {
    for (const value of pair) dictionary.set(normalize(value), pair);
  }
  for (const [alias, english] of [
    ['Adminstrator Login','Administrator Login'],['Maktaba ya nyimbo (Music Library)','Song library'],
    ['Mafunzo ya muziki (Music Training)','Music training'],['Darasa za ala mbalimbali (Instruments)','Instrument classes'],
    ['Rasilimali za muziki (Music Resources)','Music resources']
  ]) dictionary.set(normalize(alias), dictionary.get(normalize(english)));
  let language = 'en';
  try { if (localStorage.getItem(storageKey) === 'sw') language = 'sw'; } catch {}
  function translate(value) {
    const source = value.trim();
    const pair = dictionary.get(normalize(source));
    let result = pair?.[language === 'sw' ? 1 : 0];
    if (!result && language === 'sw') {
      result = source.replace(/^Page (\d+) of (\d+)$/, 'Ukurasa $1 kati ya $2')
        .replace(/^Search results for “(.*)” · (\d+) item\(s\)$/, 'Matokeo ya “$1” · jumla $2')
        .replace(/All Rights Reserved\./,'Haki zote zimehifadhiwa.')
        .replace(/^(.+) records$/, (_, label) => 'Taarifa za ' + (dictionary.get(normalize(label))?.[1] || label))
        .replace(/^\/ Music Library \/ (.*)$/, (_, end) => '/ Maktaba ya Muziki / ' + (dictionary.get(normalize(end))?.[1] || end));
    }
    return result ? value.replace(source, () => result) : value;
  }
  const textItems = [];
  const attributes = [];
  const title = document.title;
  const switcher = document.createElement('div');
  switcher.className = 'tz-language-switch';
  switcher.setAttribute('role','group');
  switcher.setAttribute('aria-label','Language / Lugha');
  const searchInput = document.querySelector('input[name="q"]:not([type="hidden"])');
  if (searchInput?.form) {
    const form = searchInput.form;
    const row = document.createElement('div');
    row.className = 'tz-search-tools';
    // Header forms contain only the search control. In library forms, pair
    // the switch with the actual input so a wrapping label stays independent.
    const anchor = form.closest('.header-inner, .topbar') ? form : searchInput;
    if (anchor === searchInput) row.classList.add('tz-field-row');
    anchor.before(row);
    row.append(switcher, anchor);
  } else {
    const host = document.querySelector('.authform, .topbar, .main-content, main') || document.body;
    if (host.matches('.topbar')) host.append(switcher);
    else host.prepend(switcher);
  }
  for (const [code,label] of [['en','English'],['sw','Kiswahili']]) {
    const button = document.createElement('button');
    button.type = 'button';
    button.lang = code;
    button.textContent = code.toUpperCase();
    button.title = label;
    button.setAttribute('aria-label',label);
    button.onclick = () => {
      language = code;
      try { localStorage.setItem(storageKey, code); } catch {}
      apply();
    };
    switcher.append(button);
  }
  const skip = 'script,style,textarea,svg,.tz-language-switch,[translate=no],.composition-name,.composition-description,.category-name,.category-slug,.category-description,.stored-file-name,.linked-composition,.catalogue td:not([colspan]),.category strong,.topbar > span';
  function isInterface(node) {
    const el = node.parentElement;
    if (!el || el.closest(skip)) return false;
    if (el.closest('option') && !el.closest('select[name=status],select[name=difficulty_level],select[name=publication_status]') && el.closest('option').value) return false;
    if (el.closest('td') && !el.closest('a,button,td[colspan],.status-pill,.file-status,[class$="cell-label"],[class*="empty-state"]')) return false;
    return true;
  }
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (walker.nextNode()) {
    const node = walker.currentNode;
    if (node.nodeValue.trim() && isInterface(node)) textItems.push([node,node.nodeValue]);
  }
  for (const el of document.querySelectorAll('[placeholder],[aria-label],[title]')) {
    if (el.closest('.tz-language-switch')) continue;
    for (const key of ['placeholder','aria-label','title']) if(el.hasAttribute(key)) attributes.push([el,key,el.getAttribute(key)]);
  }
  // Preserve submitted option values even where the original HTML omitted value.
  for (const opt of document.querySelectorAll('option:not([value])')) opt.value = opt.text;
  const originalConfirm = window.confirm.bind(window);
  window.confirm = message => originalConfirm(translate(String(message)));
  function apply() {
    document.documentElement.lang = language;
    document.title = title.split(' | ').map(translate).join(' | ');
    for (const [node,source] of textItems) node.nodeValue = translate(source);
    for (const [el,key,source] of attributes) el.setAttribute(key,translate(source));
    for (const btn of switcher.children) btn.setAttribute('aria-pressed',String(btn.lang === language));
  }
  apply();
  window.addEventListener('pageshow', () => {
    try { language = localStorage.getItem(storageKey) === 'sw' ? 'sw' : 'en'; } catch {}
    apply();
  });
  window.addEventListener('storage', evt => { if (evt.key === storageKey) {language = evt.newValue === 'sw' ? 'sw':'en'; apply();} });
})();
