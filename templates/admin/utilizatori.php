<?php
/** @var \App\Domain\Pagina $rezultat */
/** @var list<\App\Domain\Rol> $roluri */
/** @var \App\Domain\Utilizator $utilizator */
?>
<h1>Administrare</h1>
<nav class="sub-meniu" aria-label="Administrare">
    <a href="/admin/utilizatori" aria-current="page">Utilizatori</a>
    <a href="/admin/epoci">Epoci</a>
    <a href="/admin/localitati">Localități</a>
</nav>

<h2>Utilizatori (<?= e($rezultat->total) ?>)</h2>
<div class="tabel-scroll">
<table class="tabel">
    <thead><tr><th scope="col">Nume</th><th scope="col">E-mail</th><th scope="col">Rol</th><th scope="col">Cont creat</th><th scope="col"><span class="ascuns">Acțiuni</span></th></tr></thead>
    <tbody>
<?php foreach ($rezultat->elemente as $u): ?>
        <tr>
            <td><?= e($u->nume) ?></td>
            <td><?= e($u->email) ?></td>
            <td>
<?php if ($u->id === $utilizator->id): ?>
                <?= e($u->rol->eticheta()) ?> <small>(dumneavoastră)</small>
<?php else: ?>
                <form method="post" action="/admin/utilizatori/<?= e($u->id) ?>/rol" class="inline formular-rand">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <label class="ascuns" for="rol-<?= e($u->id) ?>">Rol pentru <?= e($u->nume) ?></label>
                    <select id="rol-<?= e($u->id) ?>" name="rol">
<?php foreach ($roluri as $rol): ?>
                        <option value="<?= e($rol->value) ?>"<?= $u->rol === $rol ? ' selected' : '' ?>><?= e($rol->eticheta()) ?></option>
<?php endforeach; ?>
                    </select>
                    <button class="buton buton-mic buton-contur" type="submit">Salvează</button>
                </form>
<?php endif; ?>
            </td>
            <td><?= e(data_ro($u->creatLa, 'd.m.Y')) ?></td>
            <td>
<?php if ($u->id !== $utilizator->id): ?>
                <form method="post" action="/admin/utilizatori/<?= e($u->id) ?>/sterge" class="inline" data-confirma="Ștergeți contul lui <?= e($u->nume) ?>?">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <button class="legatura legatura-pericol" type="submit">Șterge</button>
                </form>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<?= $this->partial('partials/paginare', ['rezultat' => $rezultat, 'baza' => '/admin/utilizatori', 'parametri' => []]) ?>
