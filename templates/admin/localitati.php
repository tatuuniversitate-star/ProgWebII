<?php
/** @var list<\App\Domain\Localitate> $localitati */
/** @var ?\App\Domain\Localitate $editata */
/** @var array<string,string> $erori */
/** @var array<string,mixed> $vechi */
$val = static fn (string $camp, mixed $implicit): string => (string) ($vechi[$camp] ?? $implicit ?? '');
$eroare = static fn (string $camp): string => isset($erori[$camp]) ? '<p class="eroare-camp">' . e($erori[$camp]) . '</p>' : '';
?>
<h1>Administrare</h1>
<nav class="sub-meniu" aria-label="Administrare">
    <a href="/admin/utilizatori">Utilizatori</a>
    <a href="/admin/epoci">Epoci</a>
    <a href="/admin/localitati" aria-current="page">Localități</a>
</nav>

<h2>Localități</h2>
<div class="tabel-scroll">
<table class="tabel">
    <thead><tr><th scope="col">Localitatea</th><th scope="col">Raion / regiune</th><th scope="col">Țara</th><th scope="col"><span class="ascuns">Acțiuni</span></th></tr></thead>
    <tbody>
<?php foreach ($localitati as $l): ?>
        <tr>
            <td><a href="/localitati/<?= e($l->id) ?>"><?= e($l->nume) ?></a></td>
            <td><?= e($l->regiune ?? '—') ?></td>
            <td><?= e($l->tara) ?></td>
            <td class="actiuni-rand">
                <a href="/admin/localitati/<?= e($l->id) ?>/editeaza">Modifică</a>
                <form method="post" action="/admin/localitati/<?= e($l->id) ?>/sterge" class="inline" data-confirma="Ștergeți localitatea „<?= e($l->nume) ?>”?">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <button class="legatura legatura-pericol" type="submit">Șterge</button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>

<h2><?= $editata ? 'Modificare: ' . e($editata->nume) : 'Localitate nouă' ?></h2>
<form method="post" action="<?= $editata ? '/admin/localitati/' . e($editata->id) : '/admin/localitati' ?>" class="formular" novalidate>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <div class="rand-campuri">
        <div class="camp">
            <label for="nume">Nume</label>
            <input id="nume" name="nume" value="<?= e($val('nume', $editata?->nume)) ?>" maxlength="100" required>
            <?= $eroare('nume') ?>
        </div>
        <div class="camp">
            <label for="regiune">Raion / regiune</label>
            <input id="regiune" name="regiune" value="<?= e($val('regiune', $editata?->regiune)) ?>" maxlength="100">
        </div>
        <div class="camp">
            <label for="tara">Țara</label>
            <input id="tara" name="tara" value="<?= e($val('tara', $editata?->tara ?? 'Republica Moldova')) ?>" maxlength="80">
        </div>
    </div>
    <div class="rand-campuri">
        <div class="camp">
            <label for="latitudine">Latitudine</label>
            <input id="latitudine" name="latitudine" value="<?= e($val('latitudine', $editata?->latitudine)) ?>" inputmode="decimal" placeholder="47.0105">
            <?= $eroare('latitudine') ?>
        </div>
        <div class="camp">
            <label for="longitudine">Longitudine</label>
            <input id="longitudine" name="longitudine" value="<?= e($val('longitudine', $editata?->longitudine)) ?>" inputmode="decimal" placeholder="28.8638">
            <?= $eroare('longitudine') ?>
        </div>
        <div class="camp">
            <label for="titlu_wikipedia">Titlul paginii Wikipedia</label>
            <input id="titlu_wikipedia" name="titlu_wikipedia" value="<?= e($val('titlu_wikipedia', $editata?->titluWikipedia)) ?>" maxlength="150" placeholder="Chișinău">
        </div>
    </div>
    <button class="buton" type="submit"><?= $editata ? 'Salvează' : 'Adaugă localitatea' ?></button>
<?php if ($editata): ?>
    <a class="buton buton-contur" href="/admin/localitati">Renunță</a>
<?php endif; ?>
</form>
