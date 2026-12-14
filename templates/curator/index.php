<?php
/** @var \App\Domain\Pagina $rezultat */
/** @var ?\App\Domain\StareExponat $stareFiltru */
/** @var ?string $q */
/** @var int $totalPublicate */
/** @var int $totalCiorne */
/** @var bool $esteAdmin */
$parametri = ['q' => $q, 'stare' => $stareFiltru?->value];
?>
<div class="antet-pagina">
    <h1>Panoul curatorului</h1>
    <p class="actiuni">
        <a class="buton" href="/curator/exponate/nou">+ Exponat nou</a>
        <a class="buton buton-contur" href="/curator/import">Import JSON</a>
        <a class="buton buton-contur" href="/export/exponate.csv">Export CSV</a>
        <a class="buton buton-contur" href="/export/exponate.json">Export JSON</a>
    </p>
</div>
<p class="rezumat-rezultate"><?= e($totalPublicate) ?> publicate · <?= e($totalCiorne) ?> ciorne<?= $esteAdmin ? ' (toate conturile)' : '' ?></p>

<form class="filtre" action="/curator" method="get">
    <div class="camp camp-lat">
        <label for="q">Căutare</label>
        <input id="q" name="q" type="search" value="<?= e($q) ?>" maxlength="100">
    </div>
    <div class="camp">
        <label for="stare">Stare</label>
        <select id="stare" name="stare">
            <option value="">Toate</option>
<?php foreach (\App\Domain\StareExponat::cases() as $s): ?>
            <option value="<?= e($s->value) ?>"<?= $stareFiltru === $s ? ' selected' : '' ?>><?= e($s->eticheta()) ?></option>
<?php endforeach; ?>
        </select>
    </div>
    <div class="camp camp-actiuni"><button class="buton" type="submit">Filtrează</button></div>
</form>

<?php if ($rezultat->elemente === []): ?>
<p class="gol">Nu există exponate. Începeți cu <a href="/curator/exponate/nou">primul exponat</a> sau importați un fișier JSON.</p>
<?php else: ?>
<div class="tabel-scroll">
<table class="tabel">
    <thead><tr><th scope="col">Titlu</th><th scope="col">Data</th><th scope="col">Epoca</th><th scope="col">Stare</th><?php if ($esteAdmin): ?><th scope="col">Curator</th><?php endif; ?><th scope="col"><span class="ascuns">Acțiuni</span></th></tr></thead>
    <tbody>
<?php foreach ($rezultat->elemente as $v): ?>
<?php $e = $v->exponat; ?>
        <tr>
            <td><a href="/exponate/<?= e($e->id) ?>"><?= e($e->titlu) ?></a></td>
            <td><?= e($e->data->text) ?></td>
            <td><?= e($v->epocaNume) ?></td>
            <td><span class="insigna <?= $e->estePublicat ? 'insigna-ok' : 'insigna-ciorna' ?>"><?= e($e->stare->eticheta()) ?></span></td>
<?php if ($esteAdmin): ?><td><?= e($v->curatorNume) ?></td><?php endif; ?>
            <td class="actiuni-rand">
                <a href="/curator/exponate/<?= e($e->id) ?>/editeaza">Modifică</a>
                <form method="post" action="/curator/exponate/<?= e($e->id) ?>/sterge" class="inline" data-confirma="Ștergeți definitiv exponatul „<?= e($e->titlu) ?>” împreună cu imaginile lui?">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <button class="legatura legatura-pericol" type="submit">Șterge</button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->partial('partials/paginare', ['rezultat' => $rezultat, 'baza' => '/curator', 'parametri' => $parametri]) ?>
<?php endif; ?>
