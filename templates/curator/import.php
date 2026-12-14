<?php
/** @var ?array{erori:list<string>,sarite:list<string>} $raport */
/** @var int $maxInregistrari */
?>
<h1>Import din JSON (Dublin Core)</h1>
<p>Încărcați un fișier JSON cu înregistrări în formatul exportat de această aplicație (cheile <code>dc:title</code>, <code>dc:description</code>, <code>dc:date</code> etc.). Maximum <?= e($maxInregistrari) ?> de înregistrări și 2 MB. Exponatele importate sunt create ca <strong>ciorne</strong>, ca să le puteți verifica înainte de publicare. Importul este „totul sau nimic”: dacă o înregistrare are erori, nu se salvează nimic.</p>

<?php if ($raport !== null && $raport['erori'] !== []): ?>
<div class="mesaj mesaj-eroare" role="alert">
    <p><strong>Erori găsite:</strong></p>
    <ul><?php foreach ($raport['erori'] as $eroare): ?><li><?= e($eroare) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>
<?php if ($raport !== null && $raport['sarite'] !== []): ?>
<div class="mesaj mesaj-ok"><ul><?php foreach ($raport['sarite'] as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" action="/curator/import" enctype="multipart/form-data" class="formular">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <div class="camp">
        <label for="fisier">Fișier JSON</label>
        <input id="fisier" name="fisier" type="file" accept="application/json,.json" required>
    </div>
    <button class="buton" type="submit">Importă</button>
</form>

<h2>Exemplu de înregistrare</h2>
<pre class="cod">{
  "inregistrari": [
    {
      "dc:title": ["Denar roman de argint"],
      "dc:description": ["Monedă de argint din secolul al II-lea, găsită într-un tezaur."],
      "dc:date": ["sec. II"],
      "dc:coverage": ["Orhei"],
      "dc:subject": ["numismatică", "roman"],
      "dc:creator": ["Atelier monetar imperial"],
      "dc:format": ["argint; diametru 19 mm"]
    }
  ]
}</pre>
