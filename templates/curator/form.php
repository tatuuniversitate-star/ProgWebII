<?php
/** @var ?\App\Domain\Exponat $exponat */
/** @var list<\App\Domain\Epoca> $epoci */
/** @var list<\App\Domain\Localitate> $localitati */
/** @var list<\App\Domain\Imagine> $imagini */
/** @var list<\App\Domain\Metadata> $metadate */
/** @var list<\App\Domain\ElementDublinCore> $elemente */
/** @var array<string,string> $erori */
/** @var array<string,mixed> $vechi */
$editare = $exponat !== null;
$val = static function (string $camp, mixed $implicit) use ($vechi): string {
    return (string) ($vechi[$camp] ?? $implicit ?? '');
};
$eroare = static fn (string $camp): string => isset($erori[$camp]) ? '<p id="' . e($camp) . '-eroare" class="eroare-camp">' . e($erori[$camp]) . '</p>' : '';
$epocaCurenta = (string) ($vechi['epoca_id'] ?? $exponat?->epocaId ?? '');
$localitateCurenta = (string) ($vechi['localitate_id'] ?? $exponat?->localitateId ?? '');
$stareCurenta = (string) ($vechi['stare'] ?? $exponat?->stare->value ?? 'draft');
$etichete = array_key_exists('etichete', $vechi) ? (string) $vechi['etichete'] : ($exponat !== null ? implode(', ', $exponat->etichete) : '');
?>
<div class="antet-pagina">
    <h1><?= $editare ? 'Modificare exponat' : 'Exponat nou' ?></h1>
    <p class="actiuni">
<?php if ($editare): ?>
        <a class="buton buton-contur" href="/exponate/<?= e($exponat->id) ?>">Vezi pagina publică</a>
<?php endif; ?>
        <a class="buton buton-contur" href="/curator">← Înapoi la listă</a>
    </p>
</div>

<form method="post" action="<?= $editare ? '/curator/exponate/' . e($exponat->id) : '/curator/exponate' ?>" class="formular" novalidate>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <div class="camp">
        <label for="titlu">Titlul</label>
        <input id="titlu" name="titlu" value="<?= e($val('titlu', $exponat?->titlu)) ?>" required maxlength="200">
        <?= $eroare('titlu') ?>
    </div>

    <div class="camp">
        <label for="data">Data (poate fi aproximativă)</label>
        <input id="data" name="data" value="<?= e($val('data', $exponat?->data->text)) ?>" required maxlength="80" list="exemple-data" aria-describedby="data-ajutor" data-interpretare="/api/v1/cronologie/interpretare" autocomplete="off">
        <datalist id="exemple-data">
            <option value="sec. XV"><option value="sec. XV-XVI"><option value="începutul sec. XVII"><option value="c. 1450"><option value="1453"><option value="anii 1930"><option value="mil. II î.Hr."><option value="27 august 1991">
        </datalist>
        <p id="data-ajutor" class="ajutor">Exemple: „sec. XV”, „sfârșitul sec. XIX”, „c. 1450”, „1450-1500”, „anii 1930”, „mil. II î.Hr.”.</p>
        <p id="data-previzualizare" class="previzualizare" role="status" aria-live="polite"></p>
        <?= $eroare('data') ?>
    </div>

    <div class="camp">
        <label for="descriere">Descrierea</label>
        <textarea id="descriere" name="descriere" rows="6" required maxlength="5000"><?= e($val('descriere', $exponat?->descriere)) ?></textarea>
        <p class="ajutor">Pentru a putea publica exponatul, descrierea trebuie să aibă cel puțin <?= e(\App\Service\ExponatService::DESCRIERE_MINIM_PUBLICARE) ?> de caractere.</p>
        <?= $eroare('descriere') ?>
    </div>

    <div class="rand-campuri">
        <div class="camp">
            <label for="epoca_id">Epoca</label>
            <select id="epoca_id" name="epoca_id">
                <option value="">Determinată automat din dată</option>
<?php foreach ($epoci as $epoca): ?>
                <option value="<?= e($epoca->id) ?>"<?= $epocaCurenta === (string) $epoca->id ? ' selected' : '' ?>><?= e($epoca->nume) ?></option>
<?php endforeach; ?>
            </select>
            <?= $eroare('epoca_id') ?>
        </div>
        <div class="camp">
            <label for="localitate_id">Localitatea</label>
            <select id="localitate_id" name="localitate_id">
                <option value="">Necunoscută</option>
<?php foreach ($localitati as $l): ?>
                <option value="<?= e($l->id) ?>"<?= $localitateCurenta === (string) $l->id ? ' selected' : '' ?>><?= e($l->numeComplet()) ?></option>
<?php endforeach; ?>
            </select>
            <?= $eroare('localitate_id') ?>
        </div>
        <div class="camp">
            <label for="stare">Stare</label>
            <select id="stare" name="stare">
<?php foreach (\App\Domain\StareExponat::cases() as $s): ?>
                <option value="<?= e($s->value) ?>"<?= $stareCurenta === $s->value ? ' selected' : '' ?>><?= e($s->eticheta()) ?></option>
<?php endforeach; ?>
            </select>
            <?= $eroare('stare') ?>
        </div>
    </div>

    <div class="camp">
        <label for="etichete">Etichete (subiecte, separate prin virgulă)</label>
        <input id="etichete" name="etichete" value="<?= e($etichete) ?>" maxlength="500" placeholder="numismatică, roman, monedă">
        <?= $eroare('etichete') ?>
    </div>

    <button class="buton" type="submit"><?= $editare ? 'Salvează modificările' : 'Creează exponatul' ?></button>
</form>

<?php if ($editare): ?>
<section id="imagini" class="sectiune" aria-labelledby="titlu-imagini">
    <h2 id="titlu-imagini">Imagini (<?= e(count($imagini)) ?>/<?= e(\App\Service\UploadService::MAX_IMAGINI_PE_EXPONAT) ?>)</h2>
<?php if ($imagini !== []): ?>
    <ul class="galerie-editare">
<?php foreach ($imagini as $i): ?>
        <li>
            <img src="/imagini/<?= e($i->id) ?>" alt="<?= e($i->textAlternativ) ?>" loading="lazy">
            <p class="discret"><?= e($i->numeOriginal) ?><br><?= e($i->latime) ?>×<?= e($i->inaltime) ?> · <?= e(round($i->dimensiune / 1024)) ?> KB</p>
            <details>
                <summary>Text alternativ</summary>
                <form method="post" action="/curator/imagini/<?= e($i->id) ?>" class="formular">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <label class="ascuns" for="alt-<?= e($i->id) ?>">Text alternativ pentru <?= e($i->numeOriginal) ?></label>
                    <input id="alt-<?= e($i->id) ?>" name="text_alternativ" value="<?= e($i->textAlternativ) ?>" maxlength="255">
                    <button class="buton buton-mic" type="submit">Salvează</button>
                </form>
            </details>
            <p>
<?php if ($i->principala): ?>
                <span class="insigna insigna-ok">Principală</span>
<?php else: ?>
                <form method="post" action="/curator/imagini/<?= e($i->id) ?>/principala" class="inline"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><button class="legatura" type="submit">Fă principală</button></form>
<?php endif; ?>
                <form method="post" action="/curator/imagini/<?= e($i->id) ?>/sterge" class="inline" data-confirma="Ștergeți imaginea?"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><button class="legatura legatura-pericol" type="submit">Șterge</button></form>
            </p>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <form method="post" action="/curator/exponate/<?= e($exponat->id) ?>/imagini" enctype="multipart/form-data" class="formular formular-rand">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="camp">
            <label for="imagine">Imagine nouă (JPEG, PNG, GIF sau WebP, maximum 5 MB)</label>
            <input id="imagine" name="imagine" type="file" accept="image/jpeg,image/png,image/gif,image/webp" required>
        </div>
        <div class="camp">
            <label for="text_alternativ">Text alternativ (pentru accesibilitate)</label>
            <input id="text_alternativ" name="text_alternativ" maxlength="255" placeholder="ex.: Monedă de argint cu profilul unui împărat">
        </div>
        <label class="bifa"><input type="checkbox" name="principala" value="1"> Imagine principală</label>
        <button class="buton" type="submit">Încarcă</button>
    </form>
</section>

<section id="metadate" class="sectiune" aria-labelledby="titlu-metadate">
    <h2 id="titlu-metadate">Metadate Dublin Core suplimentare</h2>
    <p>Titlul, descrierea, data, subiectele (etichetele), acoperirea (localitate și epocă) se completează automat din fișa exponatului. Aici adăugați celelalte elemente: creator, format, identificator, drepturi etc.</p>
<?php if ($metadate !== []): ?>
    <div class="tabel-scroll">
    <table class="tabel">
        <thead><tr><th scope="col">Element</th><th scope="col">Valoare</th><th scope="col">Limbă</th><th scope="col"><span class="ascuns">Acțiuni</span></th></tr></thead>
        <tbody>
<?php foreach ($metadate as $m): ?>
            <tr>
                <td><code><?= e($m->element->prefixat()) ?></code></td>
                <td><?= e($m->valoare) ?></td>
                <td><?= e($m->limba ?? '—') ?></td>
                <td class="actiuni-rand">
                    <details>
                        <summary>Modifică</summary>
                        <form method="post" action="/curator/metadate/<?= e($m->id) ?>" class="formular">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <label for="el-<?= e($m->id) ?>">Element</label>
                            <select id="el-<?= e($m->id) ?>" name="element">
<?php foreach ($elemente as $el): ?>
                                <option value="<?= e($el->value) ?>"<?= $m->element === $el ? ' selected' : '' ?>><?= e($el->prefixat()) ?></option>
<?php endforeach; ?>
                            </select>
                            <label for="val-<?= e($m->id) ?>">Valoare</label>
                            <input id="val-<?= e($m->id) ?>" name="valoare" value="<?= e($m->valoare) ?>" maxlength="1000" required>
                            <label for="lb-<?= e($m->id) ?>">Limba</label>
                            <input id="lb-<?= e($m->id) ?>" name="limba" value="<?= e($m->limba) ?>" maxlength="12">
                            <button class="buton buton-mic" type="submit">Salvează</button>
                        </form>
                    </details>
                    <form method="post" action="/curator/metadate/<?= e($m->id) ?>/sterge" class="inline" data-confirma="Ștergeți această valoare?"><input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><button class="legatura legatura-pericol" type="submit">Șterge</button></form>
                </td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>
    <form method="post" action="/curator/exponate/<?= e($exponat->id) ?>/metadate" class="formular formular-rand" novalidate>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="camp">
            <label for="element">Element</label>
            <select id="element" name="element">
<?php foreach ($elemente as $el): ?>
                <option value="<?= e($el->value) ?>"<?= ($vechi['element'] ?? '') === $el->value ? ' selected' : '' ?>><?= e($el->prefixat()) ?> — <?= e($el->eticheta()) ?></option>
<?php endforeach; ?>
            </select>
        </div>
        <div class="camp camp-lat">
            <label for="valoare">Valoare</label>
            <input id="valoare" name="valoare" value="<?= e($vechi['valoare'] ?? '') ?>" maxlength="1000" required>
            <?= $eroare('valoare') ?>
        </div>
        <div class="camp camp-ingust">
            <label for="limba">Limba</label>
            <input id="limba" name="limba" value="<?= e($vechi['limba'] ?? '') ?>" maxlength="12" placeholder="ro">
        </div>
        <button class="buton" type="submit">Adaugă</button>
    </form>
</section>

<section class="sectiune" aria-labelledby="titlu-publicare">
    <h2 id="titlu-publicare">Publicare</h2>
<?php if ($exponat->estePublicat): ?>
    <p>Exponatul este <strong>publicat</strong> și vizibil pentru toți vizitatorii.</p>
    <form method="post" action="/curator/exponate/<?= e($exponat->id) ?>/stare" class="inline">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="stare" value="draft">
        <button class="buton buton-contur" type="submit">Retrage (ciornă)</button>
    </form>
<?php else: ?>
    <p>Exponatul este o <strong>ciornă</strong>, vizibilă doar dumneavoastră și administratorilor.</p>
    <form method="post" action="/curator/exponate/<?= e($exponat->id) ?>/stare" class="inline">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="stare" value="publicat">
        <button class="buton" type="submit">Publică exponatul</button>
    </form>
<?php endif; ?>
    <form method="post" action="/curator/exponate/<?= e($exponat->id) ?>/sterge" class="inline" data-confirma="Ștergeți definitiv exponatul și imaginile lui?">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <button class="buton buton-pericol" type="submit">Șterge exponatul</button>
    </form>
</section>
<?php endif; ?>
