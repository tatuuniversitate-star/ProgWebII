<?php
/** @var list<\App\Domain\ExponatVedere> $recente */
/** @var list<\App\Domain\Epoca> $epoci */
/** @var array<int,int> $numarare */
/** @var int $total */
/** @var list<array{nume:string,total:int}> $etichete */
?>
<section class="hero">
    <h1>Muzeu virtual și arhivă digitală</h1>
    <p class="hero-sub">O colecție de <strong><?= e($total) ?></strong> exponate descrise după standardul Dublin Core, așezate pe o cronologie interactivă.</p>
    <form class="cautare-hero" action="/exponate" method="get" role="search">
        <label class="ascuns" for="q">Caută în colecție</label>
        <input id="q" name="q" type="search" placeholder="Caută: monedă, cetate, sec. XV, Soroca…" autocomplete="off" maxlength="100" data-sugestii="/api/v1/cautare/sugestii">
        <button class="buton" type="submit">Caută</button>
        <ul class="sugestii" hidden></ul>
    </form>
</section>

<section aria-labelledby="titlu-epoci">
    <h2 id="titlu-epoci">Explorează pe epoci</h2>
    <div class="epoci-grila">
<?php foreach ($epoci as $epoca): ?>
        <a class="epoca-card" href="/exponate?epoca=<?= e($epoca->id) ?>">
            <strong><?= e($epoca->nume) ?></strong>
            <span class="epoca-ani"><?= e(\App\Istorie\Cronologie::formateazaInterval($epoca->anStart, min($epoca->anSfarsit, 2100))) ?></span>
            <span class="epoca-numar"><?= e($numarare[(int) $epoca->id] ?? 0) ?> exponate</span>
        </a>
<?php endforeach; ?>
    </div>
    <p><a class="buton buton-contur" href="/cronologie">Deschide cronologia interactivă →</a></p>
</section>

<section aria-labelledby="titlu-recente">
    <h2 id="titlu-recente">Adăugate recent</h2>
<?php if ($recente === []): ?>
    <p class="gol">Încă nu există exponate publicate.</p>
<?php else: ?>
    <div class="grila">
<?php foreach ($recente as $v): ?>
<?= $this->partial('partials/exponat-card', ['v' => $v]) ?>
<?php endforeach; ?>
    </div>
<?php endif; ?>
</section>

<?php if ($etichete !== []): ?>
<section aria-labelledby="titlu-etichete">
    <h2 id="titlu-etichete">Subiecte frecvente</h2>
    <p class="etichete">
<?php foreach ($etichete as $eticheta): ?>
        <a class="eticheta" href="/exponate?eticheta=<?= e(rawurlencode($eticheta['nume'])) ?>"><?= e($eticheta['nume']) ?> <small><?= e($eticheta['total']) ?></small></a>
<?php endforeach; ?>
    </p>
</section>
<?php endif; ?>
