<?php
/** @var int $cod */
/** @var string $mesaj */
/** @var ?string $referinta */
?>
<section class="eroare-pagina">
    <p class="eroare-cod"><?= e($cod) ?></p>
    <h1><?= e($titlu) ?></h1>
    <p><?= e($mesaj) ?></p>
<?php if ($referinta !== null): ?>
    <p class="discret">Cod de referință pentru asistență: <code><?= e($referinta) ?></code></p>
<?php endif; ?>
    <p><a class="buton" href="/">Înapoi la pagina principală</a></p>
</section>
