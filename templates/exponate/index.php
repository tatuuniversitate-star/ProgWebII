<?php
/** @var \App\Domain\CriteriiCautare $criterii */
/** @var \App\Domain\Pagina $rezultat */
/** @var list<\App\Domain\Epoca> $epoci */
/** @var list<\App\Domain\Localitate> $localitati */
/** @var list<\App\Domain\Sortare> $sortari */
/** @var array<string,mixed> $parametri */
?>
<h1>Colecția</h1>

<form class="filtre" action="/exponate" method="get" role="search">
    <div class="camp camp-lat">
        <label for="q">Căutare</label>
        <input id="q" name="q" type="search" value="<?= e($criterii->q) ?>" maxlength="100" placeholder="titlu, descriere, metadate, etichete, localitate" autocomplete="off" data-sugestii="/api/v1/cautare/sugestii">
        <ul class="sugestii" hidden></ul>
    </div>
    <div class="camp">
        <label for="epoca">Epoca</label>
        <select id="epoca" name="epoca">
            <option value="">Toate</option>
<?php foreach ($epoci as $epoca): ?>
            <option value="<?= e($epoca->id) ?>"<?= $criterii->epocaId === $epoca->id ? ' selected' : '' ?>><?= e($epoca->nume) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="camp">
        <label for="localitate">Localitatea</label>
        <select id="localitate" name="localitate">
            <option value="">Toate</option>
<?php foreach ($localitati as $l): ?>
            <option value="<?= e($l->id) ?>"<?= $criterii->localitateId === $l->id ? ' selected' : '' ?>><?= e($l->nume) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="camp camp-ingust">
        <label for="de_la">Din anul</label>
        <input id="de_la" name="de_la" type="number" value="<?= e($criterii->deLa) ?>" placeholder="-500" title="Anii î.Hr. se scriu cu minus">
    </div>
    <div class="camp camp-ingust">
        <label for="pana_la">Până în anul</label>
        <input id="pana_la" name="pana_la" type="number" value="<?= e($criterii->panaLa) ?>" placeholder="1500">
    </div>
    <div class="camp">
        <label for="sortare">Sortare</label>
        <select id="sortare" name="sortare">
<?php foreach ($sortari as $s): ?>
            <option value="<?= e($s->value) ?>"<?= $criterii->sortare === $s ? ' selected' : '' ?>><?= e($s->eticheta()) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="camp camp-actiuni">
        <button class="buton" type="submit">Filtrează</button>
        <a class="buton buton-contur" href="/exponate">Resetează</a>
    </div>
</form>

<?php if ($criterii->eticheta !== null): ?>
<p class="filtru-activ">Subiect: <strong><?= e($criterii->eticheta) ?></strong> <a href="/exponate<?= e(interogare(array_diff_key($parametri, ['eticheta' => 1]))) ?>">elimină</a></p>
<?php endif; ?>

<p class="rezumat-rezultate"><?= e($rezultat->total) ?> <?= $rezultat->total === 1 ? 'exponat găsit' : 'exponate găsite' ?><?= $rezultat->totalPagini() > 1 ? ' · pagina ' . e($rezultat->pagina) . ' din ' . e($rezultat->totalPagini()) : '' ?></p>

<?php if ($rezultat->elemente === []): ?>
<p class="gol">Niciun exponat nu corespunde criteriilor. Încercați să relaxați filtrele.</p>
<?php else: ?>
<div class="grila">
<?php foreach ($rezultat->elemente as $v): ?>
<?= $this->partial('partials/exponat-card', ['v' => $v]) ?>
<?php endforeach; ?>
</div>
<?= $this->partial('partials/paginare', ['rezultat' => $rezultat, 'baza' => '/exponate', 'parametri' => $parametri]) ?>
<?php endif; ?>
