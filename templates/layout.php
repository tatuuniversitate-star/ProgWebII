<?php
/** @var string $continut */
/** @var string $titlu */
/** @var string $numeApp */
/** @var ?\App\Domain\Utilizator $utilizator */
/** @var string $csrf */
/** @var ?array{tip:string,text:string} $mesajFlash */
/** @var list<string> $scripturi */
$cale = $cale ?? '/';
$activ = static fn (string $prefix): string => str_starts_with($cale, $prefix) ? ' aria-current="page"' : '';
?>
<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titlu ?? '') ?> · <?= e($numeApp) ?></title>
    <meta name="description" content="Muzeu virtual și arhivă digitală: colecție de exponate descrise după standardul Dublin Core, cu cronologie interactivă.">
    <link rel="stylesheet" href="/assets/app.css">
    <script src="/assets/app.js" defer></script>
<?php foreach ($scripturi ?? [] as $script): ?>
    <script src="/assets/<?= e($script) ?>" defer></script>
<?php endforeach; ?>
</head>
<body>
<a class="sari" href="#continut">Sari la conținut</a>
<header class="antet">
    <div class="container antet-rand">
        <a class="brand" href="/"><span class="brand-semn" aria-hidden="true">◈</span> <?= e($numeApp) ?></a>
        <button class="meniu-buton" type="button" aria-expanded="false" aria-controls="meniu-principal">Meniu</button>
        <nav id="meniu-principal" class="meniu" aria-label="Navigare principală">
            <a href="/exponate"<?= $activ('/exponate') ?>>Colecția</a>
            <a href="/cronologie"<?= $activ('/cronologie') ?>>Cronologie</a>
            <a href="/export/exponate.json">Arhivă JSON</a>
<?php if ($utilizator !== null && $utilizator->poate(\App\Domain\Rol::Curator)): ?>
            <a href="/curator"<?= $activ('/curator') ?>>Curator</a>
<?php endif; ?>
<?php if ($utilizator !== null && $utilizator->esteAdmin()): ?>
            <a href="/admin/epoci"<?= $activ('/admin') ?>>Administrare</a>
<?php endif; ?>
        </nav>
        <div class="utilizator">
<?php if ($utilizator === null): ?>
            <a class="buton buton-mic buton-contur" href="/autentificare">Autentificare</a>
            <a class="buton buton-mic" href="/inregistrare">Cont nou</a>
<?php else: ?>
            <a class="avatar" href="/cont" title="Contul meu"><?= e($utilizator->initiala) ?></a>
            <form method="post" action="/deconectare" class="inline">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <button class="buton buton-mic buton-contur" type="submit">Deconectare</button>
            </form>
<?php endif; ?>
        </div>
    </div>
</header>

<main id="continut" class="container">
<?php if (!empty($mesajFlash)): ?>
    <div class="mesaj mesaj-<?= e($mesajFlash['tip'] === 'ok' ? 'ok' : 'eroare') ?>" role="<?= $mesajFlash['tip'] === 'ok' ? 'status' : 'alert' ?>"><?= e($mesajFlash['text']) ?></div>
<?php endif; ?>
<?= $continut ?>
</main>

<footer class="subsol">
    <div class="container">
        <p>© <?= date('Y') ?> <?= e($numeApp) ?> · Proiect didactic, Programare Web II · Metadate conform <abbr title="Dublin Core Metadata Element Set">Dublin Core</abbr></p>
        <p><a href="/export/exponate.json">Arhivă completă (JSON)</a> · <a href="/api/v1/exponate">API REST</a></p>
    </div>
</footer>
</body>
</html>
