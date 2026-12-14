<?php
/** @var list<\App\Domain\Epoca> $epoci */
/** @var ?\App\Domain\Epoca $editata */
/** @var array<string,string> $erori */
/** @var array<string,mixed> $vechi */
$val = static fn (string $camp, mixed $implicit): string => (string) ($vechi[$camp] ?? $implicit ?? '');
$eroare = static fn (string $camp): string => isset($erori[$camp]) ? '<p class="eroare-camp">' . e($erori[$camp]) . '</p>' : '';
?>
<h1>Administrare</h1>
<nav class="sub-meniu" aria-label="Administrare">
    <a href="/admin/utilizatori">Utilizatori</a>
    <a href="/admin/epoci" aria-current="page">Epoci</a>
    <a href="/admin/localitati">Localități</a>
</nav>

<h2>Epoci istorice</h2>
<p>Epocile nu se pot suprapune. Un exponat este încadrat automat în epoca ce conține mijlocul intervalului său de ani (anii î.Hr. se scriu cu minus).</p>
<div class="tabel-scroll">
<table class="tabel">
    <thead><tr><th scope="col">Epoca</th><th scope="col">De la</th><th scope="col">Până la</th><th scope="col"><span class="ascuns">Acțiuni</span></th></tr></thead>
    <tbody>
<?php foreach ($epoci as $ep): ?>
        <tr>
            <td><?= e($ep->nume) ?></td>
            <td><?= e($ep->anStart) ?></td>
            <td><?= e($ep->anSfarsit) ?></td>
            <td class="actiuni-rand">
                <a href="/admin/epoci/<?= e($ep->id) ?>/editeaza">Modifică</a>
                <form method="post" action="/admin/epoci/<?= e($ep->id) ?>/sterge" class="inline" data-confirma="Ștergeți epoca „<?= e($ep->nume) ?>”?">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <button class="legatura legatura-pericol" type="submit">Șterge</button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>

<h2><?= $editata ? 'Modificare: ' . e($editata->nume) : 'Epocă nouă' ?></h2>
<form method="post" action="<?= $editata ? '/admin/epoci/' . e($editata->id) : '/admin/epoci' ?>" class="formular" novalidate>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <div class="camp">
        <label for="nume">Nume</label>
        <input id="nume" name="nume" value="<?= e($val('nume', $editata?->nume)) ?>" maxlength="80" required>
        <?= $eroare('nume') ?>
    </div>
    <div class="rand-campuri">
        <div class="camp">
            <label for="an_start">Anul de început</label>
            <input id="an_start" name="an_start" type="number" value="<?= e($val('an_start', $editata?->anStart)) ?>" required>
            <?= $eroare('an_start') ?>
        </div>
        <div class="camp">
            <label for="an_sfarsit">Anul de sfârșit</label>
            <input id="an_sfarsit" name="an_sfarsit" type="number" value="<?= e($val('an_sfarsit', $editata?->anSfarsit)) ?>" required>
            <?= $eroare('an_sfarsit') ?>
        </div>
    </div>
    <div class="camp">
        <label for="descriere">Descriere</label>
        <textarea id="descriere" name="descriere" rows="3" maxlength="1000"><?= e($val('descriere', $editata?->descriere)) ?></textarea>
    </div>
    <button class="buton" type="submit"><?= $editata ? 'Salvează' : 'Adaugă epoca' ?></button>
<?php if ($editata): ?>
    <a class="buton buton-contur" href="/admin/epoci">Renunță</a>
<?php endif; ?>
</form>
