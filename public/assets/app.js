// Funcții generale. Fără cod inline: pagina respectă Content-Security-Policy "script-src 'self'".
(function () {
    'use strict';

    // Meniul pe ecrane mici
    var buton = document.querySelector('.meniu-buton');
    var meniu = document.getElementById('meniu-principal');
    if (buton && meniu) {
        buton.addEventListener('click', function () {
            var deschis = meniu.classList.toggle('deschis');
            buton.setAttribute('aria-expanded', String(deschis));
        });
    }

    // Confirmare înainte de acțiuni distructive: <form data-confirma="Text">
    document.addEventListener('submit', function (ev) {
        var mesaj = ev.target && ev.target.getAttribute ? ev.target.getAttribute('data-confirma') : null;
        if (mesaj && !window.confirm(mesaj)) {
            ev.preventDefault();
        }
    });

    // Galerie: miniatura aleasă devine imaginea mare
    var mare = document.getElementById('imagine-mare');
    document.querySelectorAll('.miniaturi a[data-mare]').forEach(function (a) {
        a.addEventListener('click', function (ev) {
            if (!mare) { return; }
            ev.preventDefault();
            mare.src = a.getAttribute('data-mare');
            mare.alt = a.getAttribute('data-alt') || '';
        });
    });

    // Căutare cu sugestii: <input data-sugestii="/api/v1/cautare/sugestii">
    document.querySelectorAll('input[data-sugestii]').forEach(function (camp) {
        var lista = camp.parentElement.querySelector('.sugestii');
        if (!lista) { return; }
        var temporizator = null;
        var controler = null;

        function inchide() { lista.hidden = true; lista.textContent = ''; }

        camp.addEventListener('input', function () {
            clearTimeout(temporizator);
            var text = camp.value.trim();
            if (text.length < 2) { inchide(); return; }
            temporizator = setTimeout(function () {
                if (controler) { controler.abort(); }
                controler = new AbortController();
                fetch(camp.getAttribute('data-sugestii') + '?q=' + encodeURIComponent(text), {
                    headers: { 'Accept': 'application/json' },
                    signal: controler.signal
                })
                    .then(function (r) { return r.ok ? r.json() : { sugestii: [] }; })
                    .then(function (date) {
                        lista.textContent = '';
                        (date.sugestii || []).forEach(function (s) {
                            var li = document.createElement('li');
                            var a = document.createElement('a');
                            a.href = '/exponate/' + encodeURIComponent(s.id);
                            a.textContent = s.titlu + ' ';
                            var mic = document.createElement('small');
                            mic.textContent = s.data_text;
                            a.appendChild(mic);
                            li.appendChild(a);
                            lista.appendChild(li);
                        });
                        lista.hidden = lista.children.length === 0;
                    })
                    .catch(function () { /* cerere anulată sau rețea indisponibilă: lista rămâne goală */ });
            }, 250);
        });
        document.addEventListener('click', function (ev) {
            if (!camp.parentElement.contains(ev.target)) { inchide(); }
        });
        camp.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') { inchide(); }
        });
    });
})();
