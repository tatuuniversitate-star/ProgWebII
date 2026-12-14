<?php
/** @var \App\Domain\CriteriiCautare $criterii */
/** @var bool $descrescator */
/** @var array{total:int,limite:array{min:?int,max:?int},epoci:list<array<string,mixed>>,grupuri:list<array<string,mixed>>} $date */
/** @var list<\App\Domain\Localitate> $localitati */
?>
<h1>Cronologie interactivă</h1>
<p class="intro">Exponatele sunt așezate în ordine cronologică și grupate pe secole. Datele aproximative („sec. XV”, „c. 1450”) sunt tratate ca intervale de ani. Filtrele actualizează lista fără reîncărcarea paginii.</p>

<form id="filtre-cronologie" class="filtre" action="/cronologie" method="get" data-api="/api/v1/cronologie">
    <div class="camp">
        <label for="c-epoca">Epoca</label>
        <select id="c-epoca" name="epoca">
            <option value="">Toate</option>
<?php foreach ($date['epoci'] as $epoca): ?>
            <option value="<?= e($epoca['id']) ?>"<?= $criterii->epocaId === $epoca['id'] ? ' selected' : '' ?>><?= e($epoca['nume']) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="camp">
        <label for="c-localitate">Localitatea</label>
        <select id="c-localitate" name="localitate">
            <option value="">Toate</option>
<?php foreach ($localitati as $l): ?>
            <option value="<?= e($l->id) ?>"<?= $criterii->localitateId === $l->id ? ' selected' : '' ?>><?= e($l->nume) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="camp camp-ingust">
        <label for="c-de-la">Din anul</label>
        <input id="c-de-la" name="de_la" type="number" value="<?= e($criterii->deLa) ?>" placeholder="-500">
    </div>
    <div class="camp camp-ingust">
        <label for="c-pana-la">Până în anul</label>
        <input id="c-pana-la" name="pana_la" type="number" value="<?= e($criterii->panaLa) ?>" placeholder="1900">
    </div>
    <div class="camp">
        <label for="c-q">Text</label>
        <input id="c-q" name="q" type="search" value="<?= e($criterii->q) ?>" maxlength="100" placeholder="ex.: monedă">
    </div>
    <div class="camp">
        <label for="c-ordine">Ordine</label>
        <select id="c-ordine" name="ordine">
            <option value="asc"<?= $descrescator ? '' : ' selected' ?>>Vechi → nou</option>
            <option value="desc"<?= $descrescator ? ' selected' : '' ?>>Nou → vechi</option>
        </select>
    </div>
    <div class="camp camp-actiuni">
        <button class="buton" type="submit">Aplică</button>
        <a class="buton buton-contur" href="/cronologie">Resetează</a>
    </div>
</form>

<p id="stare-cronologie" class="rezumat-rezultate" role="status" aria-live="polite">
    <?= e($date['total']) ?> <?= $date['total'] === 1 ? 'exponat' : 'exponate' ?>
<?php if ($date['limite']['min'] !== null): ?>
    · de la <?= e(\App\Istorie\Cronologie::formateazaAn((int) $date['limite']['min'])) ?> la <?= e(\App\Istorie\Cronologie::formateazaAn((int) $date['limite']['max'])) ?>
<?php endif; ?>
</p>

<div id="cronologie" class="cronologie">
<?php if ($date['grupuri'] === []): ?>
    <p class="gol">Niciun exponat nu corespunde filtrelor alese.</p>
<?php endif; ?>
<?php foreach ($date['grupuri'] as $grup): ?>
    <section class="cron-grup">
        <h2 class="cron-secol"><?= e($grup['eticheta']) ?></h2>
        <ol class="cron-axa">
<?php foreach ($grup['exponate'] as $el): ?>
            <li class="cron-element">
                <span class="cron-punct" aria-hidden="true"></span>
                <div class="cron-card">
<?php if ($el['imagine'] !== null): ?>
                    <img src="<?= e($el['imagine']) ?>" alt="" loading="lazy">
<?php endif; ?>
                    <div>
                        <p class="cron-data"><?= e($el['data_text']) ?> <span class="discret">(<?= e($el['interval']) ?>)</span></p>
                        <h3><a href="<?= e($el['url']) ?>"><?= e($el['titlu']) ?></a></h3>
                        <p class="discret"><?= e($el['epoca']) ?><?= $el['localitate'] !== null ? ' · ' . e($el['localitate']) : '' ?></p>
                    </div>
                </div>
            </li>
<?php endforeach; ?>
        </ol>
    </section>
<?php endforeach; ?>
</div>
