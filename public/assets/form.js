// Formularul exponatului: previzualizează cum este înțeleasă data scrisă liber (fetch către API).
(function () {
    'use strict';

    var camp = document.getElementById('data');
    var iesire = document.getElementById('data-previzualizare');
    if (!camp || !iesire || !camp.getAttribute('data-interpretare')) { return; }

    var temporizator = null;
    var controler = null;

    function arata(text, valida) {
        iesire.textContent = text;
        iesire.classList.toggle('invalida', !valida);
    }

    function interpreteaza() {
        var text = camp.value.trim();
        if (text === '') { arata('', true); return; }
        if (controler) { controler.abort(); }
        controler = new AbortController();
        fetch(camp.getAttribute('data-interpretare') + '?data=' + encodeURIComponent(text), {
            headers: { 'Accept': 'application/json' },
            signal: controler.signal
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.valida) {
                    arata('Data nu este recunoscută. Încercați de exemplu „sec. XV” sau „c. 1450”.', false);
                    return;
                }
                arata('Interpretat ca ' + d.interval + ' · ' + d.precizie.toLowerCase() + (d.aproximativ ? ' (aproximativ)' : '') +
                    (d.epoca ? ' · epoca: ' + d.epoca : ''), true);
            })
            .catch(function (e) { if (e.name !== 'AbortError') { arata('', true); } });
    }

    camp.addEventListener('input', function () {
        clearTimeout(temporizator);
        temporizator = setTimeout(interpreteaza, 300);
    });
    interpreteaza();
})();
