<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Rol;
use App\Exception\TooManyRequestsException;
use App\Exception\ValidationException;
use App\Repository\RememberTokenRepository;
use App\Repository\UtilizatorRepository;
use App\Service\AuthService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class AuthServiceTest extends TestCase
{
    private TestApp $app;
    private AuthService $auth;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->auth = $this->app->get(AuthService::class);
    }

    /** @return array<string,string> */
    private static function dateInregistrare(string $email = 'ana@exemplu.ro'): array
    {
        return ['nume' => 'Ana Pop', 'email' => $email, 'parola' => 'Parola-buna-1', 'parola_confirmare' => 'Parola-buna-1'];
    }

    public function testInregistrareaCreeazaUnVizitatorCuParolaHash(): void
    {
        $u = $this->auth->inregistreaza(self::dateInregistrare('ANA@Exemplu.ro'));

        $this->assertSame(Rol::Vizitator, $u->rol, 'Conturile noi nu pot fi curator sau admin');
        $this->assertSame('ana@exemplu.ro', $u->email);
        $this->assertNotSame('Parola-buna-1', $u->parolaHash);
        $this->assertTrue(password_verify('Parola-buna-1', $u->parolaHash));
        $this->assertStringStartsWith('$2y$', $u->parolaHash, 'bcrypt');
        $this->assertTrue($this->app->log->areEveniment('securitate', 'cont_creat'));
    }

    public function testRolulNuPoateFiAlesLaInregistrare(): void
    {
        $u = $this->auth->inregistreaza(self::dateInregistrare() + ['rol' => 'admin']);

        $this->assertSame(Rol::Vizitator, $u->rol, 'Câmpul „rol” trimis de client este ignorat (mass assignment)');
    }

    /** @return iterable<string,array{array<string,string>,string}> */
    public static function inregistrariInvalide(): iterable
    {
        yield 'nume lipsă' => [['nume' => ''], 'nume'];
        yield 'e-mail invalid' => [['email' => 'nu-e-email'], 'email'];
        yield 'parolă scurtă' => [['parola' => 'Scurta1', 'parola_confirmare' => 'Scurta1'], 'parola'];
        yield 'parolă fără cifră' => [['parola' => 'FaraCifreAici', 'parola_confirmare' => 'FaraCifreAici'], 'parola'];
        yield 'parolă fără literă' => [['parola' => '1234567890', 'parola_confirmare' => '1234567890'], 'parola'];
        yield 'parolă peste limita bcrypt' => [['parola' => str_repeat('a1', 40), 'parola_confirmare' => str_repeat('a1', 40)], 'parola'];
        yield 'parole diferite' => [['parola_confirmare' => 'Alta-parola-2'], 'parola_confirmare'];
        yield 'parola egală cu e-mailul' => [['email' => 'parola1234@x.ro', 'parola' => 'parola1234@x.ro', 'parola_confirmare' => 'parola1234@x.ro'], 'parola'];
    }

    /** @param array<string,string> $modificari */
    #[DataProvider('inregistrariInvalide')]
    public function testInregistrareInvalida(array $modificari, string $campEroare): void
    {
        try {
            $this->auth->inregistreaza($modificari + self::dateInregistrare());
            $this->fail('Trebuia ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($campEroare, $e->errors);
        }
    }

    public function testEmailDuplicatEsteRefuzatIndiferentDeMajuscule(): void
    {
        $this->auth->inregistreaza(self::dateInregistrare('ana@exemplu.ro'));

        try {
            $this->auth->inregistreaza(self::dateInregistrare('ANA@EXEMPLU.RO'));
            $this->fail('Trebuia ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors);
        }
    }

    public function testAutentificareaReusita(): void
    {
        $u = $this->app->utilizator(Rol::Curator, 'curator@exemplu.ro');

        $rezultat = $this->auth->autentifica('  CURATOR@exemplu.ro ', TestApp::PAROLA, '10.0.0.1');

        $this->assertSame($u->id, $rezultat?->id);
        $this->assertTrue($this->app->log->areEveniment('securitate', 'login_ok'));
    }

    public function testParolaGresitaSiContInexistentDauAcelasRezultat(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');

        $this->assertNull($this->auth->autentifica('ana@exemplu.ro', 'gresita', '10.0.0.1'));
        $this->assertNull($this->auth->autentifica('nimeni@exemplu.ro', TestApp::PAROLA, '10.0.0.1'));
        $this->assertNull($this->auth->autentifica('', '', '10.0.0.1'));
        $this->assertTrue($this->app->log->areEveniment('securitate', 'login_esuat'));
    }

    public function testParolaNuApareInJurnal(): void
    {
        $this->auth->autentifica('ana@exemplu.ro', 'ParolaSecretaDeTest9', '10.0.0.1');

        $this->assertStringNotContainsString('ParolaSecretaDeTest9', json_encode($this->app->log->evenimente, JSON_THROW_ON_ERROR));
    }

    public function testBlocareaDupaCinciIncercariEsuate(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        for ($i = 0; $i < 5; ++$i) {
            $this->assertNull($this->auth->autentifica('ana@exemplu.ro', 'gresita' . $i, '10.0.0.1'));
        }

        try {
            // chiar și cu parola corectă, contul este blocat temporar
            $this->auth->autentifica('ana@exemplu.ro', TestApp::PAROLA, '10.0.0.1');
            $this->fail('Trebuia 429');
        } catch (TooManyRequestsException $e) {
            $this->assertSame(429, $e->status());
            $this->assertGreaterThan(0, $e->retryAfter);
            $this->assertLessThanOrEqual(900, $e->retryAfter);
        }
        $this->assertTrue($this->app->log->areEveniment('securitate', 'login_blocat'));
    }

    public function testBlocareaSeEliberaDupaFereastraDeTimp(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        for ($i = 0; $i < 5; ++$i) {
            $this->auth->autentifica('ana@exemplu.ro', 'x', '10.0.0.1');
        }
        $this->app->ceas->avanseaza('+16 minutes');

        $this->assertNotNull($this->auth->autentifica('ana@exemplu.ro', TestApp::PAROLA, '10.0.0.1'));
    }

    public function testBlocareaUnuiContNuAfecteazaAltIp(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        for ($i = 0; $i < 5; ++$i) {
            $this->auth->autentifica('ana@exemplu.ro', 'x', '10.0.0.1');
        }

        $this->assertNotNull($this->auth->autentifica('ana@exemplu.ro', TestApp::PAROLA, '10.0.0.2'));
    }

    public function testLimitaPeIpProtejeLaIncercariPeMaiMulteConturi(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        for ($i = 0; $i < 20; ++$i) {
            $this->auth->autentifica("cont{$i}@exemplu.ro", 'x', '10.9.9.9');
        }

        $this->expectException(TooManyRequestsException::class);
        $this->auth->autentifica('ana@exemplu.ro', TestApp::PAROLA, '10.9.9.9');
    }

    public function testParolaVecheSeReinnoiesteLaCostNou(): void
    {
        $u = $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        $u->schimbaParola(password_hash(TestApp::PAROLA, PASSWORD_BCRYPT, ['cost' => 4]));
        $this->app->get(UtilizatorRepository::class)->save($u);
        $app = new TestApp(['BCRYPT_COST' => '5']);
        $user = $app->utilizator(Rol::Vizitator, 'bob@exemplu.ro');
        $user->schimbaParola(password_hash(TestApp::PAROLA, PASSWORD_BCRYPT, ['cost' => 4]));
        $app->get(UtilizatorRepository::class)->save($user);

        $app->get(AuthService::class)->autentifica('bob@exemplu.ro', TestApp::PAROLA, '10.0.0.1');

        $dupa = $app->get(UtilizatorRepository::class)->findByEmail('bob@exemplu.ro');
        $this->assertSame(5, password_get_info((string) $dupa?->parolaHash)['options']['cost']);
    }

    public function testRememberMeRoteșteTokenulLaFiecareFolosire(): void
    {
        $u = $this->app->utilizator(Rol::Curator);
        $cookie = $this->auth->emiteRemember($u, true);

        $this->assertSame(AuthService::COOKIE_REMEMBER, $cookie->nume);
        $this->assertTrue($cookie->httpOnly);
        $this->assertTrue($cookie->securizat);
        $this->assertSame('Lax', $cookie->sameSite);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{24}\.[a-f0-9]{64}$/', $cookie->valoare);

        $rezultat = $this->auth->dinCookieRemember($cookie->valoare, true);
        $this->assertSame($u->id, $rezultat[0]->id ?? null);
        $nou = $rezultat[1] ?? null;
        $this->assertNotNull($nou);
        $this->assertNotSame($cookie->valoare, $nou->valoare);

        $this->assertNull($this->auth->dinCookieRemember($cookie->valoare, true), 'Tokenul vechi nu mai funcționează');
    }

    public function testValidatorulSeStocheazaDoarCaHash(): void
    {
        $u = $this->app->utilizator();
        $cookie = $this->auth->emiteRemember($u, false);
        [$selector, $validator] = explode('.', $cookie->valoare);

        $rand = $this->app->get(RememberTokenRepository::class)->gaseste($selector);

        $this->assertSame(hash('sha256', $validator), $rand['validator_hash'] ?? null);
        $this->assertStringNotContainsString($validator, (string) json_encode($this->app->pdo()->query('SELECT * FROM sesiuni_persistente')->fetchAll()));
    }

    public function testValidatorGresitInvalideazaToateSesiunilePersistente(): void
    {
        $u = $this->app->utilizator();
        $a = $this->auth->emiteRemember($u, false);
        $b = $this->auth->emiteRemember($u, false);
        [$selector] = explode('.', $a->valoare);

        $rezultat = $this->auth->dinCookieRemember($selector . '.' . str_repeat('0', 64), false);

        $this->assertNull($rezultat);
        $this->assertTrue($this->app->log->areEveniment('securitate', 'remember_furt_suspectat'));
        $this->assertNull($this->auth->dinCookieRemember($b->valoare, false), 'Și celelalte dispozitive sunt deconectate');
    }

    public function testRememberExpiratSiFormatInvalid(): void
    {
        $u = $this->app->utilizator();
        $cookie = $this->auth->emiteRemember($u, false);
        $this->app->ceas->avanseaza('+31 days');

        $this->assertNull($this->auth->dinCookieRemember($cookie->valoare, false));
        $this->assertNull($this->auth->dinCookieRemember('prostii', false));
        $this->assertNull($this->auth->dinCookieRemember(str_repeat('a', 24) . '.' . str_repeat('b', 64), false));
    }

    public function testDeconectareaStergeTokenulPersistent(): void
    {
        $cookie = $this->auth->emiteRemember($this->app->utilizator(), false);

        $this->auth->uitaRemember($cookie->valoare);

        $this->assertNull($this->auth->dinCookieRemember($cookie->valoare, false));
    }
}
