<?php
/** @var string $next */
/** @var array<string,string> $erori */
/** @var array<string,mixed> $vechi */
?>
<section class="formular-centrat">
    <h1>Autentificare</h1>
<?php if (isset($erori['general'])): ?>
    <div class="mesaj mesaj-eroare" role="alert"><?= e($erori['general']) ?></div>
<?php endif; ?>
    <form method="post" action="/autentificare" class="formular" novalidate>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="camp">
            <label for="email">Adresa de e-mail</label>
            <input id="email" name="email" type="email" value="<?= e($vechi['email'] ?? '') ?>" autocomplete="username" required autofocus>
        </div>
        <div class="camp">
            <label for="parola">Parola</label>
            <input id="parola" name="parola" type="password" autocomplete="current-password" required>
        </div>
        <label class="bifa"><input type="checkbox" name="tine_minte" value="1"> Ține-mă minte 30 de zile pe acest dispozitiv</label>
        <button class="buton" type="submit">Intră în cont</button>
    </form>
    <p>Nu aveți cont? <a href="/inregistrare">Creați unul</a>.</p>
</section>
