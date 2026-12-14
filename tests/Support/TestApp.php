<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Bootstrap;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Container;
use App\Core\Csrf;
use App\Core\LoggerInterface;
use App\Core\Migrator;
use App\Domain\Epoca;
use App\Domain\Exponat;
use App\Domain\Localitate;
use App\Domain\Rol;
use App\Domain\StareExponat;
use App\Domain\Utilizator;
use App\Http\ArraySession;
use App\Http\Kernel;
use App\Http\Request;
use App\Http\Response;
use App\Http\SessionInterface;
use App\Repository\ImagineRepository;
use App\Repository\LocalitateRepository;
use App\Repository\UtilizatorRepository;
use App\Service\AuthService;
use App\Service\ExponatService;
use App\Service\HttpClient;
use App\Service\TokenService;
use App\Service\UploadService;
use PDO;

/**
 * Aplicația completă, în memorie, pentru teste de integrare și funcționale:
 * SQLite în memorie, sesiune în memorie, ceas fix, jurnal și client HTTP false.
 */
final class TestApp
{
    public const string PAROLA = 'Parola-de-test-1';

    public readonly Container $container;
    public readonly Config $config;
    public readonly ArraySession $sesiune;
    public readonly ArrayLogger $log;
    public readonly FixedClock $ceas;
    public readonly FakeHttpClient $http;
    public readonly string $directorUpload;
    private static ?PDO $conexiuneMysql = null;
    private int $contor = 0;

    /** @param array<string,string> $suplimentar valori de configurare care le înlocuiesc pe cele implicite */
    public function __construct(array $suplimentar = [])
    {
        $baza = dirname(__DIR__, 2);
        $this->directorUpload = sys_get_temp_dir() . '/muzeu-test-' . bin2hex(random_bytes(6));
        $this->config = new Config($suplimentar + [
            'APP_ENV' => 'testing',
            'APP_NAME' => 'Muzeu Test',
            'APP_URL' => 'http://muzeu.test',
            'DB_DSN' => getenv('TEST_DB_DSN') ?: 'sqlite::memory:',
            'DB_USER' => getenv('TEST_DB_USER') ?: '',
            'DB_PASS' => getenv('TEST_DB_PASS') ?: '',
            'BCRYPT_COST' => '4',
            'UPLOAD_DIR' => $this->directorUpload,
            'UPLOAD_MAX_BYTES' => '200000',
            'CORS_ORIGINS' => 'https://client.test',
        ], $baza);

        $this->sesiune = new ArraySession();
        $this->log = new ArrayLogger();
        $this->ceas = new FixedClock();
        $this->http = new FakeHttpClient();

        $c = Bootstrap::container($this->config);
        $this->container = $c;
        // Pe MySQL se refolosește o singură conexiune (altfel PHPUnit, care păstrează obiectele testelor, depășește max_connections).
        $pdo = str_starts_with($this->config->string('DB_DSN'), 'sqlite')
            ? \App\Core\Database::conecteaza($this->config)
            : (self::$conexiuneMysql ??= \App\Core\Database::conecteaza($this->config));
        $c->seteaza(PDO::class, $pdo);
        $c->seteaza(SessionInterface::class, $this->sesiune);
        $c->seteaza(LoggerInterface::class, $this->log);
        $c->seteaza(Clock::class, $this->ceas);
        $c->seteaza(HttpClient::class, $this->http);
        $c->leaga(UploadService::class, static fn(Container $c): UploadService => new UploadService(
            $c->get(Config::class),
            $c->get(ImagineRepository::class),
            $c->get(Clock::class),
            $c->get(LoggerInterface::class),
            true,
        ));
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            $this->golesteBaza($pdo); // suita poate rula și pe MySQL/MariaDB: TEST_DB_DSN=mysql:host=...;dbname=...
        }
        (new Migrator($pdo, $baza . '/migrations', $this->ceas))->ruleaza();
    }

    private function golesteBaza(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')?->fetchAll(PDO::FETCH_COLUMN) ?: [] as $tabela) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $tabela) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function __destruct()
    {
        foreach (glob($this->directorUpload . '/*') ?: [] as $fisier) {
            @unlink($fisier);
        }
        @rmdir($this->directorUpload);
    }

    /**
     * @template T of object
     * @param class-string<T> $clasa
     * @return T
     */
    public function get(string $clasa): object
    {
        return $this->container->get($clasa);
    }

    public function pdo(): PDO
    {
        return $this->container->get(PDO::class);
    }

    public function kernel(): Kernel
    {
        return $this->container->get(Kernel::class);
    }

    public function utilizator(Rol $rol = Rol::Vizitator, ?string $email = null): Utilizator
    {
        ++$this->contor;
        $email ??= $rol->value . $this->contor . '@test.ro';

        return $this->get(UtilizatorRepository::class)->save(new Utilizator(
            ucfirst($rol->value) . ' ' . $this->contor,
            $email,
            $this->get(AuthService::class)->hash(self::PAROLA),
            $rol,
            $this->ceas->acum(),
        ));
    }

    public function localitate(string $nume = 'Soroca'): Localitate
    {
        return $this->get(LocalitateRepository::class)->save(new Localitate($nume, 'raionul ' . $nume, 'Republica Moldova', 48.15, 28.29, $nume));
    }

    /** @param array<string,mixed> $date */
    public function exponat(Utilizator $curator, array $date = []): Exponat
    {
        return $this->get(ExponatService::class)->creeaza($curator, $date + [
            'titlu' => 'Exponat de test ' . (++$this->contor),
            'descriere' => 'O descriere suficient de lungă pentru a putea publica exponatul.',
            'data' => 'sec. XV',
            'stare' => StareExponat::Publicat->value,
        ]);
    }

    public function epoca(string $slug): Epoca
    {
        return $this->get(\App\Repository\EpocaRepository::class)->findBySlug($slug) ?? throw new \RuntimeException("Epoca {$slug} lipsește.");
    }

    public function token(Utilizator $utilizator): string
    {
        return $this->get(TokenService::class)->emite($utilizator, 'test', 30)['token'];
    }

    /** Autentifică utilizatorul în sesiunea de test (ca după un login reușit). */
    public function logheaza(Utilizator $utilizator): void
    {
        $this->sesiune->set('utilizator_id', $utilizator->id);
    }

    public function csrf(): string
    {
        return $this->get(Csrf::class)->token();
    }

    /** @param array<string,mixed> $post */
    public function web(string $metoda, string $uri, array $post = [], bool $cuCsrf = true, array $antete = [], array $cookie = [], array $fisiere = []): Response
    {
        if ($cuCsrf && $metoda !== 'GET') {
            $post['_csrf'] = $this->csrf();
        }

        return $this->kernel()->trateaza(Request::creeaza($metoda, $uri, $post, $antete, $cookie, '', $fisiere));
    }

    /** @param array<string,mixed>|null $json */
    public function api(string $metoda, string $uri, ?array $json = null, ?string $token = null, array $antete = []): Response
    {
        if ($token !== null) {
            $antete['Authorization'] = 'Bearer ' . $token;
        }
        if ($json !== null) {
            $antete['Content-Type'] = 'application/json';
        }

        return $this->kernel()->trateaza(Request::creeaza(
            $metoda,
            $uri,
            [],
            $antete,
            [],
            $json !== null ? json_encode($json, JSON_THROW_ON_ERROR) : '',
        ));
    }

    /** @return array<string,mixed> */
    public static function json(Response $raspuns): array
    {
        return json_decode($raspuns->corp, true, 512, JSON_THROW_ON_ERROR);
    }

    /** O imagine PNG validă de 1×1 pixel. */
    public static function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
    }

    /** Creează un fișier temporar și întoarce un element de tip $_FILES. @return array<string,mixed> */
    public function fisierIncarcat(string $continut, string $nume = 'poza.png'): array
    {
        $cale = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents((string) $cale, $continut);

        return ['name' => $nume, 'type' => 'image/png', 'tmp_name' => $cale, 'error' => UPLOAD_ERR_OK, 'size' => strlen($continut)];
    }
}
