<?php
/** @var \App\Domain\Utilizator $utilizator */
/** @var list<array{id:int,nume:string,creat_la:string,expira_la:string,ultima_folosire:?string}> $tokenuri */
/** @var ?array{token:string,expira:string} $tokenNou */
/** @var array<string,string> $erori */
/** @var array<string,mixed> $vechi */
?>
<h1>Contul meu</h1>
<dl class="fisa">
    <dt>Nume</dt><dd><?= e($utilizator->nume) ?></dd>
    <dt>E-mail</dt><dd><?= e($utilizator->email) ?></dd>
    <dt>Rol</dt><dd><?= e($utilizator->rol->eticheta()) ?></dd>
    <dt>Cont creat</dt><dd><?= e(data_ro($utilizator->creatLa)) ?></dd>
</dl>

<section aria-labelledby="titlu-profil">
    <h2 id="titlu-profil">Profil</h2>
    <form method="post" action="/cont/profil" class="formular formular-rand" novalidate>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="camp">
            <label for="nume-profil">Numele afișat</label>
            <input id="nume-profil" name="nume" value="<?= e($vechi['nume'] ?? $utilizator->nume) ?>" maxlength="80" required autocomplete="name">
            <?php if (isset($erori['nume'])): ?><p class="eroare-camp"><?= e($erori['nume']) ?></p><?php endif; ?>
        </div>
        <button class="buton" type="submit">Salvează</button>
    </form>
</section>

<section aria-labelledby="titlu-parola">
    <h2 id="titlu-parola">Schimbarea parolei</h2>
    <form method="post" action="/cont/parola" class="formular" novalidate>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="camp">
            <label for="parola_curenta">Parola curentă</label>
            <input id="parola_curenta" name="parola_curenta" type="password" autocomplete="current-password" required>
            <?php if (isset($erori['parola_curenta'])): ?><p class="eroare-camp"><?= e($erori['parola_curenta']) ?></p><?php endif; ?>
        </div>
        <div class="camp">
            <label for="parola-noua">Parola nouă</label>
            <input id="parola-noua" name="parola" type="password" autocomplete="new-password" required minlength="10" maxlength="72">
            <p class="ajutor">Cel puțin 10 caractere, cu o literă și o cifră. Celelalte dispozitive vor fi deconectate.</p>
            <?php if (isset($erori['parola'])): ?><p class="eroare-camp"><?= e($erori['parola']) ?></p><?php endif; ?>
        </div>
        <div class="camp">
            <label for="parola-confirmare">Confirmați parola nouă</label>
            <input id="parola-confirmare" name="parola_confirmare" type="password" autocomplete="new-password" required>
            <?php if (isset($erori['parola_confirmare'])): ?><p class="eroare-camp"><?= e($erori['parola_confirmare']) ?></p><?php endif; ?>
        </div>
        <button class="buton" type="submit">Schimbă parola</button>
    </form>
</section>

<section aria-labelledby="titlu-tokenuri">
    <h2 id="titlu-tokenuri">Tokenuri pentru API</h2>
    <p>Un token permite aplicațiilor externe să folosească API-ul REST în numele dumneavoastră (antet <code>Authorization: Bearer …</code>). Tokenul se afișează o singură dată; în baza de date se păstrează doar un hash.</p>

<?php if ($tokenNou !== null): ?>
    <div class="mesaj mesaj-ok" role="status">
        <p><strong>Tokenul nou</strong> (valabil până la <?= e($tokenNou['expira']) ?>). Copiați-l acum, nu va mai putea fi văzut:</p>
        <p><code class="token"><?= e($tokenNou['token']) ?></code></p>
    </div>
<?php endif; ?>

    <form method="post" action="/cont/tokenuri" class="formular formular-rand">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="camp">
            <label for="nume-token">Denumire</label>
            <input id="nume-token" name="denumire" value="<?= e($vechi['denumire'] ?? '') ?>" maxlength="80" required placeholder="ex.: Postman">
            <?php if (isset($erori['denumire'])): ?><p class="eroare-camp"><?= e($erori['denumire']) ?></p><?php endif; ?>
        </div>
        <div class="camp camp-ingust">
            <label for="zile">Valabilitate</label>
            <select id="zile" name="zile">
                <option value="7">7 zile</option>
                <option value="30" selected>30 de zile</option>
                <option value="90">90 de zile</option>
            </select>
        </div>
        <button class="buton" type="submit">Generează token</button>
    </form>

<?php if ($tokenuri !== []): ?>
    <div class="tabel-scroll">
    <table class="tabel">
        <thead><tr><th scope="col">Denumire</th><th scope="col">Creat</th><th scope="col">Expiră</th><th scope="col">Ultima folosire</th><th scope="col"><span class="ascuns">Acțiuni</span></th></tr></thead>
        <tbody>
<?php foreach ($tokenuri as $t): ?>
            <tr>
                <td><?= e($t['nume']) ?></td>
                <td><?= e(data_ro($t['creat_la'], 'd.m.Y')) ?></td>
                <td><?= e(data_ro($t['expira_la'], 'd.m.Y')) ?></td>
                <td><?= e(data_ro($t['ultima_folosire'])) ?></td>
                <td>
                    <form method="post" action="/cont/tokenuri/<?= e($t['id']) ?>/sterge" class="inline" data-confirma="Revocați tokenul?">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <button class="legatura" type="submit">Revocă</button>
                    </form>
                </td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>
</section>
