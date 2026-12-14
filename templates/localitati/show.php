<?php
/** @var \App\Domain\Localitate $localitate */
/** @var \App\Domain\Pagina $rezultat */
/** @var ?array{titlu:string,rezumat:string,url:string} $wikipedia */
?>
<nav class="firimituri" aria-label="Locație"><a href="/exponate">Colecția</a> › <span><?= e($localitate->nume) ?></span></nav>
<h1><?= e($localitate->nume) ?></h1>
<p class="discret"><?= e($localitate->regiune) ?><?= $localitate->regiune ? ', ' : '' ?><?= e($localitate->tara) ?>
<?php if ($localitate->latitudine !== null && $localitate->longitudine !== null): ?>
    · <a href="https://www.openstreetmap.org/?mlat=<?= e($localitate->latitudine) ?>&amp;mlon=<?= e($localitate->longitudine) ?>#map=12/<?= e($localitate->latitudine) ?>/<?= e($localitate->longitudine) ?>" rel="noopener noreferrer" target="_blank">vezi pe hartă</a>
<?php endif; ?>
</p>

<?php if ($wikipedia !== null): ?>
<aside class="wiki">
    <h2>Despre localitate</h2>
    <p><?= e($wikipedia['rezumat']) ?></p>
    <p class="discret">Sursă: <a href="<?= e($wikipedia['url']) ?>" rel="noopener noreferrer" target="_blank">Wikipedia — <?= e($wikipedia['titlu']) ?></a> (obținut prin API-ul REST Wikipedia)</p>
</aside>
<?php endif; ?>

<h2>Exponate din <?= e($localitate->nume) ?> (<?= e($rezultat->total) ?>)</h2>
<?php if ($rezultat->elemente === []): ?>
<p class="gol">Nu există exponate publicate asociate acestei localități.</p>
<?php else: ?>
<div class="grila">
<?php foreach ($rezultat->elemente as $v): ?>
<?= $this->partial('partials/exponat-card', ['v' => $v]) ?>
<?php endforeach; ?>
</div>
<?php endif; ?>
