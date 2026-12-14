<?php
/** @var \App\Domain\Pagina $rezultat */
/** @var string $baza */
/** @var array<string,mixed> $parametri */
if ($rezultat->totalPagini() <= 1) {
    return;
}
$total = $rezultat->totalPagini();
$curenta = $rezultat->pagina;
$de = max(1, $curenta - 2);
$pana = min($total, $curenta + 2);
?>
<nav class="paginare" aria-label="Paginare">
<?php if ($rezultat->areAnterioara()): ?>
    <a href="<?= e($baza . interogare($parametri + ['pagina' => $curenta - 1])) ?>" rel="prev">← Anterioara</a>
<?php endif; ?>
<?php for ($i = $de; $i <= $pana; ++$i): ?>
    <a href="<?= e($baza . interogare($parametri + ['pagina' => $i])) ?>"<?= $i === $curenta ? ' aria-current="page" class="curenta"' : '' ?>><?= $i ?></a>
<?php endfor; ?>
<?php if ($rezultat->areUrmatoare()): ?>
    <a href="<?= e($baza . interogare($parametri + ['pagina' => $curenta + 1])) ?>" rel="next">Următoarea →</a>
<?php endif; ?>
</nav>
