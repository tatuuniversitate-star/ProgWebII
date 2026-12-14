// Cronologia interactivă: filtrele actualizează lista prin fetch, fără reîncărcarea paginii.
// Datele din API sunt inserate doar cu textContent (fără innerHTML), deci nu există risc de XSS.
(function () {
    'use strict';

    var formular = document.getElementById('filtre-cronologie');
    var radacina = document.getElementById('cronologie');
    var stare = document.getElementById('stare-cronologie');
    if (!formular || !radacina) { return; }

    var temporizator = null;
    var controler = null;

    function an(valoare) {
        return valoare > 0 ? String(valoare) : Math.abs(valoare) + ' î.Hr.';
    }

    function element(tag, clasa, text) {
        var el = document.createElement(tag);
        if (clasa) { el.className = clasa; }
        if (text !== undefined) { el.textContent = text; }
        return el;
    }

    function deseneaza(date) {
        radacina.textContent = '';
        if (!date.grupuri.length) {
            radacina.appendChild(element('p', 'gol', 'Niciun exponat nu corespunde filtrelor alese.'));
        }
        date.grupuri.forEach(function (grup) {
            var sectiune = element('section', 'cron-grup');
            sectiune.appendChild(element('h2', 'cron-secol', grup.eticheta));
            var lista = element('ol', 'cron-axa');
            grup.exponate.forEach(function (ex) {
                var li = element('li', 'cron-element');
                var punct = element('span', 'cron-punct');
                punct.setAttribute('aria-hidden', 'true');
                li.appendChild(punct);

                var card = element('div', 'cron-card');
                if (ex.imagine) {
                    var img = document.createElement('img');
                    img.src = ex.imagine;
                    img.alt = '';
                    img.loading = 'lazy';
                    card.appendChild(img);
                }
                var corp = document.createElement('div');
                var data = element('p', 'cron-data', ex.data_text + ' ');
                data.appendChild(element('span', 'discret', '(' + ex.interval + ')'));
                corp.appendChild(data);
                var h3 = document.createElement('h3');
                var link = document.createElement('a');
                link.href = ex.url;
                link.textContent = ex.titlu;
                h3.appendChild(link);
                corp.appendChild(h3);
                corp.appendChild(element('p', 'discret', ex.epoca + (ex.localitate ? ' · ' + ex.localitate : '')));
                card.appendChild(corp);
                li.appendChild(card);
                lista.appendChild(li);
            });
            sectiune.appendChild(lista);
            radacina.appendChild(sectiune);
        });

        var text = date.total + (date.total === 1 ? ' exponat' : ' exponate');
        if (date.limite && date.limite.min !== null) {
            text += ' · de la ' + an(date.limite.min) + ' la ' + an(date.limite.max);
        }
        stare.textContent = text;
    }

    function parametri() {
        var p = new URLSearchParams();
        new FormData(formular).forEach(function (valoare, cheie) {
            if (String(valoare).trim() !== '') { p.set(cheie, String(valoare).trim()); }
        });
        return p;
    }

    function actualizeaza() {
        var p = parametri();
        if (controler) { controler.abort(); }
        controler = new AbortController();
        radacina.classList.add('cron-incarca');
        fetch(formular.getAttribute('data-api') + '?' + p.toString(), {
            headers: { 'Accept': 'application/json' },
            signal: controler.signal
        })
            .then(function (r) {
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                return r.json();
            })
            .then(function (date) {
                deseneaza(date);
                history.replaceState(null, '', p.toString() ? '?' + p.toString() : location.pathname);
                radacina.classList.remove('cron-incarca');
            })
            .catch(function (eroare) {
                if (eroare.name === 'AbortError') { return; }
                radacina.classList.remove('cron-incarca');
                stare.textContent = 'Lista nu a putut fi actualizată. Încercați din nou.';
            });
    }

    function programeaza() {
        clearTimeout(temporizator);
        temporizator = setTimeout(actualizeaza, 250);
    }

    formular.addEventListener('submit', function (ev) { ev.preventDefault(); actualizeaza(); });
    formular.addEventListener('change', programeaza);
    formular.addEventListener('input', function (ev) {
        if (ev.target && (ev.target.type === 'search' || ev.target.type === 'number')) { programeaza(); }
    });
})();
