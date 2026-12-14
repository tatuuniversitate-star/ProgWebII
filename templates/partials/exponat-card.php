<?php
/** @var \App\Domain\ExponatVedere $v */
$e = $v->exponat;
?>
<article class="card">
    <a class="card-imagine" href="/exponate/<?= e($e->id) ?>" tabindex="-1" aria-hidden="true">
<?php if ($v->imagineId !== null): ?>
        <img src="/imagini/<?= e($v->imagineId) ?>" alt="" loading="lazy">
<?php else: ?>
        <span class="fara-imagine">◈</span>
<?php endif; ?>
    </a>
    <div class="card-corp">
        <p class="card-meta"><span class="eticheta-data"><?= e($e->data->text) ?></span> · <?= e($v->epocaNume) ?></p>
        <h3><a href="/exponate/<?= e($e->id) ?>"><?= e($e->titlu) ?></a></h3>
<?php if ($v->localitateNume !== null): ?>
        <p class="card-loc">📍 <?= e($v->localitateNume) ?></p>
<?php endif; ?>
<?php if (!$e->estePublicat): ?>
        <p><span class="insigna insigna-ciorna">Ciornă</span></p>
<?php endif; ?>
    </div>
</article>
