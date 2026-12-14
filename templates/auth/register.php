<?php
/** @var array<string,string> $erori */
/** @var array<string,mixed> $vechi */
$camp = static function (string $nume) use ($erori): string {
    return isset($erori[$nume]) ? '<p id="' . e($nume) . '-eroare" class="eroare-camp">' . e($erori[$nume]) . '</p>' : '';
};
?>
<section class="formular-centrat">
    <h1>Cont nou</h1>
    <form method="post" action="/inregistrare" class="formular" novalidate>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="camp">
            <label for="nume">Numele dumneavoastră</label>
            <input id="nume" name="nume" value="<?= e($vechi['nume'] ?? '') ?>" autocomplete="name" required maxlength="80">
            <?= $camp('nume') ?>
        </div>
        <div class="camp">
            <label for="email">Adresa de e-mail</label>
            <input id="email" name="email" type="email" value="<?= e($vechi['email'] ?? '') ?>" autocomplete="email" required>
            <?= $camp('email') ?>
        </div>
        <div class="camp">
            <label for="parola">Parola</label>
            <input id="parola" name="parola" type="password" autocomplete="new-password" required minlength="10" maxlength="72" aria-describedby="parola-ajutor">
            <p id="parola-ajutor" class="ajutor">Cel puțin 10 caractere, cu o literă și o cifră.</p>
            <?= $camp('parola') ?>
        </div>
        <div class="camp">
            <label for="parola_confirmare">Confirmați parola</label>
            <input id="parola_confirmare" name="parola_confirmare" type="password" autocomplete="new-password" required>
            <?= $camp('parola_confirmare') ?>
        </div>
        <button class="buton" type="submit">Creează contul</button>
    </form>
    <p>Aveți deja cont? <a href="/autentificare">Autentificați-vă</a>.</p>
</section>
