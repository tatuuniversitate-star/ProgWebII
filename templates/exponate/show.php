<?php
/** @var \App\Domain\ExponatVedere $vedere */
/** @var list<\App\Domain\Imagine> $imagini */
/** @var array<string,list<string>> $dublinCore */
/** @var list<\App\Domain\Comentariu> $comentarii */
/** @var bool $poateEdita */
/** @var ?\App\Domain\Utilizator $utilizator */
/** @var array<string,string> $erori */
/** @var array<string,mixed> $vechi */
$e = $vedere->exponat;
$data = $e->data;
?>
<nav class="firimituri" aria-label="Locație"><a href="/exponate">Colecția</a> › <a href="/exponate?epoca=<?= e($e->epocaId) ?>"><?= e($vedere->epocaNume) ?></a> › <span><?= e($e->titlu) ?></span></nav>

<article class="exponat">
    <div class="exponat-galerie">
<?php if ($imagini === []): ?>
        <div class="fara-imagine fara-imagine-mare" role="img" aria-label="Fără imagine">◈</div>
<?php else: ?>
        <figure class="imagine-principala">
            <img id="imagine-mare" src="/imagini/<?= e($imagini[0]->id) ?>" alt="<?= e($imagini[0]->textAlternativ !== '' ? $imagini[0]->textAlternativ : $e->titlu) ?>" width="<?= e($imagini[0]->latime) ?>" height="<?= e($imagini[0]->inaltime) ?>">
        </figure>
<?php if (count($imagini) > 1): ?>
        <ul class="miniaturi">
<?php foreach ($imagini as $i): ?>
            <li><a href="/imagini/<?= e($i->id) ?>" data-mare="/imagini/<?= e($i->id) ?>" data-alt="<?= e($i->textAlternativ !== '' ? $i->textAlternativ : $e->titlu) ?>"><img src="/imagini/<?= e($i->id) ?>" alt="" loading="lazy"></a></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
<?php endif; ?>
    </div>

    <div class="exponat-info">
        <h1><?= e($e->titlu) ?></h1>
<?php if (!$e->estePublicat): ?>
        <p><span class="insigna insigna-ciorna">Ciornă: vizibilă doar autorului și administratorilor</span></p>
<?php endif; ?>
        <dl class="fisa">
            <dt>Datare</dt>
            <dd>
                <strong><?= e($data->text) ?></strong>
                <span class="discret">(<?= e(\App\Istorie\Cronologie::formateazaInterval($data->start, $data->sfarsit)) ?> · <?= e(mb_strtolower($data->precizie->eticheta())) ?><?= $data->circa ? ', aproximativ' : '' ?>)</span>
            </dd>
            <dt>Epoca</dt>
            <dd><a href="/exponate?epoca=<?= e($e->epocaId) ?>"><?= e($vedere->epocaNume) ?></a></dd>
<?php if ($vedere->localitateNume !== null): ?>
            <dt>Localitatea</dt>
            <dd><a href="/localitati/<?= e($e->localitateId) ?>"><?= e($vedere->localitateNume) ?></a></dd>
<?php endif; ?>
            <dt>Curator</dt>
            <dd><?= e($vedere->curatorNume) ?></dd>
            <dt>Vizualizări</dt>
            <dd><?= e($e->vizualizari) ?></dd>
        </dl>

        <div class="descriere"><?= nl2br(e($e->descriere)) ?></div>

<?php if ($e->etichete !== []): ?>
        <p class="etichete">
<?php foreach ($e->etichete as $eticheta): ?>
            <a class="eticheta" href="/exponate?eticheta=<?= e(rawurlencode($eticheta)) ?>"><?= e($eticheta) ?></a>
<?php endforeach; ?>
        </p>
<?php endif; ?>

<?php if ($poateEdita): ?>
        <p><a class="buton buton-contur" href="/curator/exponate/<?= e($e->id) ?>/editeaza">Modifică exponatul</a></p>
<?php endif; ?>
    </div>
</article>

<section class="dc" aria-labelledby="titlu-dc">
    <h2 id="titlu-dc">Metadate Dublin Core</h2>
    <div class="tabel-scroll">
        <table class="tabel">
            <thead><tr><th scope="col">Element</th><th scope="col">Valori</th></tr></thead>
            <tbody>
<?php foreach ($dublinCore as $cheie => $valori): ?>
<?php $el = \App\Domain\ElementDublinCore::dinCheie($cheie); ?>
                <tr>
                    <th scope="row"><code><?= e($cheie) ?></code><br><small><?= e($el?->eticheta()) ?></small></th>
                    <td><?= implode('<br>', array_map(static fn (string $v): string => e(mb_strlen($v) > 220 ? mb_substr($v, 0, 220) . '…' : $v), $valori)) ?></td>
                </tr>
<?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p><a class="buton buton-contur buton-mic" href="/exponate/<?= e($e->id) ?>/dublin-core.json">Descarcă înregistrarea JSON</a></p>
</section>

<section id="comentarii" aria-labelledby="titlu-comentarii">
    <h2 id="titlu-comentarii">Comentarii (<?= e(count($comentarii)) ?>)</h2>
<?php if (!$e->estePublicat): ?>
    <p class="discret">Comentariile sunt disponibile după publicarea exponatului.</p>
<?php elseif ($utilizator === null): ?>
    <p><a href="/autentificare?next=<?= e(rawurlencode('/exponate/' . $e->id)) ?>">Autentificați-vă</a> pentru a comenta.</p>
<?php else: ?>
    <form method="post" action="/exponate/<?= e($e->id) ?>/comentarii" class="formular formular-comentariu">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="camp">
            <label for="text">Comentariul dumneavoastră</label>
            <textarea id="text" name="text" rows="3" maxlength="1000" required aria-describedby="text-eroare"><?= e($vechi['text'] ?? '') ?></textarea>
            <?php if (isset($erori['text'])): ?><p id="text-eroare" class="eroare-camp"><?= e($erori['text']) ?></p><?php endif; ?>
        </div>
        <button class="buton" type="submit">Publică</button>
    </form>
<?php endif; ?>

<?php foreach ($comentarii as $c): ?>
    <article class="comentariu">
        <header><strong><?= e($c->autorNume) ?></strong> <time datetime="<?= e($c->creatLa->format('c')) ?>"><?= e(data_ro($c->creatLa)) ?></time></header>
        <p><?= nl2br(e($c->text)) ?></p>
<?php if ($utilizator !== null && $c->utilizatorId === $utilizator->id): ?>
        <details>
            <summary>Modifică</summary>
            <form method="post" action="/comentarii/<?= e($c->id) ?>" class="formular formular-comentariu">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <label class="ascuns" for="mod-<?= e($c->id) ?>">Textul comentariului</label>
                <textarea id="mod-<?= e($c->id) ?>" name="text" rows="3" maxlength="1000" required><?= e($c->text) ?></textarea>
                <button class="buton buton-mic" type="submit">Salvează</button>
            </form>
        </details>
<?php endif; ?>
<?php if ($utilizator !== null && ($c->utilizatorId === $utilizator->id || $poateEdita)): ?>
        <form method="post" action="/comentarii/<?= e($c->id) ?>/sterge" class="inline" data-confirma="Ștergeți comentariul?">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button class="legatura" type="submit">Șterge</button>
        </form>
<?php endif; ?>
    </article>
<?php endforeach; ?>
</section>
