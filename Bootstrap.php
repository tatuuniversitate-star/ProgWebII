<?php

declare(strict_types=1);

namespace App;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\FileLogger;
use App\Core\LoggerInterface;
use App\Core\SystemClock;
use App\Core\View;
use App\Http\Kernel;
use App\Http\NativeSession;
use App\Http\Router;
use App\Http\SessionInterface;
use App\Repository\ComentariuRepository;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;
use App\Repository\ImagineRepository;
use App\Repository\LocalitateRepository;
use App\Repository\MetadataRepository;
use App\Repository\PdoComentariuRepository;
use App\Repository\PdoEpocaRepository;
use App\Repository\PdoExponatRepository;
use App\Repository\PdoImagineRepository;
use App\Repository\PdoLocalitateRepository;
use App\Repository\PdoMetadataRepository;
use App\Repository\PdoUtilizatorRepository;
use App\Repository\UtilizatorRepository;
use App\Service\CurlHttpClient;
use App\Service\HttpClient;
use ErrorException;
use PDO;
use Throwable;

/** Asamblarea aplicației: configurația, serviciile din container și tratarea erorilor PHP. */
final class Bootstrap
{
    public static function config(string $basePath): Config
    {
        $config = new Config(Env::incarca($basePath . '/.env'), $basePath);
        $config->cere(['APP_ENV', 'DB_DSN']);

        return $config;
    }

    public static function container(Config $config): Container
    {
        $c = new Container();
        $c->seteaza(Config::class, $config);
        $c->seteaza(Container::class, $c);

        $c->leaga(Clock::class, static fn(): Clock => new SystemClock());
        $c->leaga(PDO::class, static fn(Container $c): PDO => Database::conecteaza($c->get(Config::class)));
        $c->leaga(LoggerInterface::class, static fn(Container $c): LoggerInterface => new FileLogger(
            $c->get(Config::class)->cale('var/log'),
            $c->get(Clock::class),
        ));
        $c->leaga(SessionInterface::class, static fn(): SessionInterface => new NativeSession());
        $c->leaga(View::class, static fn(Container $c): View => new View($c->get(Config::class)->basePath . '/templates'));
        $c->leaga(HttpClient::class, static fn(): HttpClient => new CurlHttpClient());

        $c->leaga(UtilizatorRepository::class, static fn(Container $c): UtilizatorRepository => new PdoUtilizatorRepository($c->get(PDO::class)));
        $c->leaga(ExponatRepository::class, static fn(Container $c): ExponatRepository => new PdoExponatRepository($c->get(PDO::class)));
        $c->leaga(EpocaRepository::class, static fn(Container $c): EpocaRepository => new PdoEpocaRepository($c->get(PDO::class)));
        $c->leaga(LocalitateRepository::class, static fn(Container $c): LocalitateRepository => new PdoLocalitateRepository($c->get(PDO::class)));
        $c->leaga(ImagineRepository::class, static fn(Container $c): ImagineRepository => new PdoImagineRepository($c->get(PDO::class)));
        $c->leaga(MetadataRepository::class, static fn(Container $c): MetadataRepository => new PdoMetadataRepository($c->get(PDO::class)));
        $c->leaga(ComentariuRepository::class, static fn(Container $c): ComentariuRepository => new PdoComentariuRepository($c->get(PDO::class)));

        $c->leaga(Router::class, static function () use ($config): Router {
            $router = new Router();
            (require $config->basePath . '/config/routes.php')($router);

            return $router;
        });

        return $c;
    }

    public static function kernel(Container $container): Kernel
    {
        return $container->get(Kernel::class);
    }

    /** Erorile PHP devin excepții (nu sunt ignorate în tăcere), iar ce scapă ajunge în jurnal (OWASP A09, A10). */
    public static function inregistreazaErori(Config $config, LoggerInterface $log): void
    {
        ini_set('display_errors', $config->debug() ? '1' : '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);
        date_default_timezone_set('UTC');
        header_remove('X-Powered-By');

        set_error_handler(static function (int $nivel, string $mesaj, string $fisier, int $linie): bool {
            if (!(error_reporting() & $nivel)) {
                return false;
            }
            throw new ErrorException($mesaj, 0, $nivel, $fisier, $linie);
        });
        set_exception_handler(static function (Throwable $e) use ($log): void {
            $ref = bin2hex(random_bytes(4));
            $log->error('exceptie_globala', ['ref' => $ref, 'exceptie' => $e]);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo "A apărut o eroare internă. Cod de referință: {$ref}";
        });
    }
}
