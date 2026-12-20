// Follow the existing language switch without modifying it.
(() => { const chart = document.querySelector('.tz-chart'); if (!chart) return; const sync = () => { chart.dataset.lang = document.documentElement.lang.toLowerCase().startsWith('sw') ? 'sw' : 'en'; }; sync(); new MutationObserver(sync).observe(document.documentElement,{attributes:true,attributeFilter:['lang']}); })();
