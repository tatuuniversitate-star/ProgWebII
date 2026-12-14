<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Config;
use App\Core\LoggerInterface;
use App\Domain\Imagine;
use App\Exception\UploadException;
use App\Repository\ImagineRepository;
use finfo;
use Throwable;

/**
 * Încărcarea imaginilor, în mod securizat (OWASP A01/A02/A05): dimensiune limitată,
 * tipul MIME determinat din conținut (nu din extensie sau din antetul clientului),
 * imaginea trebuie să poată fi decodată, numele este generat aleatoriu, iar fișierul
 * este stocat în afara directorului public.
 */
final class UploadService
{
    public const array TIPURI = [
        'image/jpeg' => ['ext' => 'jpg', 'tip' => IMAGETYPE_JPEG],
        'image/png' => ['ext' => 'png', 'tip' => IMAGETYPE_PNG],
        'image/gif' => ['ext' => 'gif', 'tip' => IMAGETYPE_GIF],
        'image/webp' => ['ext' => 'webp', 'tip' => IMAGETYPE_WEBP],
    ];
    public const int MAX_IMAGINI_PE_EXPONAT = 10;
    private const int DIMENSIUNE_MAXIMA_PIXELI = 10000;

    /** @param bool $acceptaFisiereLocale doar pentru teste: acceptă fișiere care nu provin dintr-o cerere HTTP */
    public function __construct(
        private readonly Config $config,
        private readonly ImagineRepository $imagini,
        private readonly Clock $clock,
        private readonly LoggerInterface $log,
        private readonly bool $acceptaFisiereLocale = false,
    ) {}

    public function director(): string
    {
        return rtrim($this->config->cale($this->config->string('UPLOAD_DIR', 'storage/uploads')), '/');
    }

    /**
     * @param array<string,mixed> $fisier un element din $_FILES
     * @throws UploadException
     */
    public function salveaza(int $exponatId, array $fisier, ?string $textAlternativ, bool $principala): Imagine
    {
        $eroare = $fisier['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($eroare !== UPLOAD_ERR_OK) {
            throw new UploadException($this->mesajEroare(is_int($eroare) ? $eroare : UPLOAD_ERR_NO_FILE));
        }
        $temporar = $fisier['tmp_name'] ?? null;
        if (!is_string($temporar) || $temporar === '' || !is_file($temporar)) {
            throw new UploadException('Fișierul încărcat nu a fost găsit.');
        }
        if (!$this->acceptaFisiereLocale && !is_uploaded_file($temporar)) {
            $this->log->securitate('upload_suspect', ['motiv' => 'fișier care nu provine dintr-o încărcare HTTP']);
            throw new UploadException('Fișierul nu provine dintr-o încărcare validă.');
        }

        $dimensiune = (int) filesize($temporar);
        $maxim = $this->config->int('UPLOAD_MAX_BYTES', 5 * 1024 * 1024);
        if ($dimensiune <= 0 || $dimensiune > $maxim) {
            throw new UploadException('Imaginea trebuie să aibă cel mult ' . round($maxim / 1048576, 1) . ' MB.');
        }

        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($temporar);
        if (!isset(self::TIPURI[$mime])) {
            $this->log->securitate('upload_respins', ['mime' => $mime]);
            throw new UploadException('Sunt acceptate doar imagini JPEG, PNG, GIF sau WebP.');
        }
        $info = @getimagesize($temporar);
        if ($info === false || $info[2] !== self::TIPURI[$mime]['tip'] || $info[0] < 1 || $info[1] < 1) {
            $this->log->securitate('upload_respins', ['motiv' => 'imagine nedecodabilă sau tip inconsecvent', 'mime' => $mime]);
            throw new UploadException('Fișierul nu este o imagine validă.');
        }
        if ($info[0] > self::DIMENSIUNE_MAXIMA_PIXELI || $info[1] > self::DIMENSIUNE_MAXIMA_PIXELI) {
            throw new UploadException('Imaginea are prea mulți pixeli (maximum ' . self::DIMENSIUNE_MAXIMA_PIXELI . ' × ' . self::DIMENSIUNE_MAXIMA_PIXELI . ').');
        }
        if ($this->imagini->numara($exponatId) >= self::MAX_IMAGINI_PE_EXPONAT) {
            throw new UploadException('Un exponat poate avea cel mult ' . self::MAX_IMAGINI_PE_EXPONAT . ' imagini.');
        }

        $director = $this->director();
        if (!is_dir($director) && !mkdir($director, 0750, true) && !is_dir($director)) {
            throw new UploadException('Directorul de stocare nu poate fi creat.');
        }
        $nume = bin2hex(random_bytes(16)) . '.' . self::TIPURI[$mime]['ext'];
        $destinatie = $director . '/' . $nume;
        $mutat = $this->acceptaFisiereLocale ? copy($temporar, $destinatie) : move_uploaded_file($temporar, $destinatie);
        if (!$mutat) {
            throw new UploadException('Imaginea nu a putut fi salvată.');
        }
        chmod($destinatie, 0640);

        $primaImagine = $this->imagini->numara($exponatId) === 0;
        $imagine = new Imagine(
            exponatId: $exponatId,
            fisier: $nume,
            numeOriginal: $this->curataNume((string) ($fisier['name'] ?? 'imagine')),
            mime: $mime,
            dimensiune: $dimensiune,
            latime: $info[0],
            inaltime: $info[1],
            textAlternativ: mb_substr(trim((string) $textAlternativ), 0, 255),
            principala: $principala || $primaImagine,
            creatLa: $this->clock->acum(),
        );
        try {
            $this->imagini->save($imagine);
            if ($imagine->principala && $imagine->id !== null) {
                $this->imagini->seteazaPrincipala($exponatId, $imagine->id);
            }
        } catch (Throwable $e) {
            @unlink($destinatie); // nu lăsăm fișiere orfane dacă înregistrarea în baza de date eșuează
            throw $e;
        }

        return $imagine;
    }

    public function stergeFisier(string $nume): void
    {
        if (preg_match('/^[a-f0-9]{32}\.(jpg|png|gif|webp)$/', $nume) !== 1) {
            return;
        }
        $cale = $this->director() . '/' . $nume;
        if (is_file($cale)) {
            @unlink($cale);
        }
    }

    /** Calea sigură a unui fișier stocat sau null dacă nu există / iese din director. */
    public function cale(string $nume): ?string
    {
        if (preg_match('/^[a-f0-9]{32}\.(jpg|png|gif|webp)$/', $nume) !== 1) {
            return null;
        }
        $cale = $this->director() . '/' . $nume;

        return is_file($cale) ? $cale : null;
    }

    private function curataNume(string $nume): string
    {
        $nume = basename(str_replace('\\', '/', $nume));
        $nume = (string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $nume);

        return mb_substr($nume !== '' ? $nume : 'imagine', 0, 255);
    }

    private function mesajEroare(int $cod): string
    {
        return match ($cod) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Fișierul depășește dimensiunea maximă permisă.',
            UPLOAD_ERR_PARTIAL => 'Fișierul a fost încărcat doar parțial. Încercați din nou.',
            UPLOAD_ERR_NO_FILE => 'Alegeți o imagine de încărcat.',
            default => 'Încărcarea fișierului a eșuat.',
        };
    }
}
