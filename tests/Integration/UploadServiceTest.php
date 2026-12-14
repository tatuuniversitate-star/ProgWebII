<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Rol;
use App\Exception\UploadException;
use App\Repository\ImagineRepository;
use App\Service\UploadService;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class UploadServiceTest extends TestCase
{
    private TestApp $app;
    private UploadService $upload;
    private int $exponatId;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->upload = $this->app->get(UploadService::class);
        $this->exponatId = (int) $this->app->exponat($this->app->utilizator(Rol::Curator))->id;
    }

    public function testSalveazaOImagineValida(): void
    {
        $imagine = $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png(), 'Poza mea.PNG'), 'Un vas', false);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\.png$/', $imagine->fisier, 'Numele este generat aleatoriu, nu derivat din cel trimis de client');
        $this->assertSame('image/png', $imagine->mime);
        $this->assertSame(1, $imagine->latime);
        $this->assertSame('Poza mea.PNG', $imagine->numeOriginal);
        $this->assertTrue($imagine->principala, 'Prima imagine devine principală');
        $this->assertFileExists($this->upload->cale($imagine->fisier) ?? '');
    }

    public function testFisierulEsteStocatInAfaraDirectoruluiPublic(): void
    {
        $imagine = $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png()), null, false);
        $cale = (string) $this->upload->cale($imagine->fisier);

        $this->assertStringStartsNotWith(dirname(__DIR__, 2) . '/public', $cale);
        $this->assertSame($this->app->directorUpload, dirname($cale));
    }

    public function testRefuzaUnFisierPhpDeghizatInImagine(): void
    {
        $fisier = $this->app->fisierIncarcat('<?php system($_GET["c"]); ?>', 'shell.jpg');
        $fisier['type'] = 'image/jpeg'; // antetul trimis de client nu contează

        try {
            $this->upload->salveaza($this->exponatId, $fisier, null, false);
            $this->fail('Trebuia UploadException');
        } catch (UploadException $e) {
            $this->assertStringContainsString('JPEG, PNG, GIF sau WebP', $e->getMessage());
        }
        $this->assertTrue($this->app->log->areEveniment('securitate', 'upload_respins'));
        $this->assertSame([], glob($this->app->directorUpload . '/*') ?: []);
    }

    public function testRefuzaSvgSiHtml(): void
    {
        foreach (['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', '<html><script>alert(1)</script></html>'] as $continut) {
            try {
                $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat($continut, 'x.png'), null, false);
                $this->fail('Trebuia UploadException');
            } catch (UploadException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testRefuzaOImagineTruncata(): void
    {
        $this->expectException(UploadException::class);
        $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(substr(TestApp::png(), 0, 20)), null, false);
    }

    public function testRefuzaFisiereleMaiMariDecatLimita(): void
    {
        $mare = TestApp::png() . str_repeat('x', 250000); // limita din TestApp este 200000 de octeți

        try {
            $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat($mare), null, false);
            $this->fail('Trebuia UploadException');
        } catch (UploadException $e) {
            $this->assertStringContainsString('cel mult', $e->getMessage());
        }
    }

    public function testRefuzaFisierGol(): void
    {
        $this->expectException(UploadException::class);
        $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(''), null, false);
    }

    public function testCodurileDeEroareAleLuiPhpDauMesajePrietenoase(): void
    {
        foreach ([UPLOAD_ERR_INI_SIZE => 'dimensiunea', UPLOAD_ERR_NO_FILE => 'Alegeți', UPLOAD_ERR_PARTIAL => 'parțial'] as $cod => $fragment) {
            try {
                $this->upload->salveaza($this->exponatId, ['error' => $cod, 'tmp_name' => '', 'name' => 'x'], null, false);
                $this->fail('Trebuia UploadException');
            } catch (UploadException $e) {
                $this->assertStringContainsString($fragment, $e->getMessage());
            }
        }
    }

    public function testFaraModulDeTestSeAcceptaDoarFisiereIncarcateLaCerere(): void
    {
        $strict = new UploadService(
            $this->app->config,
            $this->app->get(ImagineRepository::class),
            $this->app->ceas,
            $this->app->log,
        );

        try {
            $strict->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png()), null, false);
            $this->fail('Trebuia UploadException');
        } catch (UploadException) {
            $this->assertTrue($this->app->log->areEveniment('securitate', 'upload_suspect'));
        }
    }

    public function testCelMultZeceImaginiPeExponat(): void
    {
        for ($i = 0; $i < UploadService::MAX_IMAGINI_PE_EXPONAT; ++$i) {
            $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png()), null, false);
        }

        $this->expectException(UploadException::class);
        $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png()), null, false);
    }

    public function testDoarOImagineEstePrincipala(): void
    {
        $repo = $this->app->get(ImagineRepository::class);
        $a = $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png()), null, false);
        $b = $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png()), null, true);

        $imagini = $repo->dinExponat($this->exponatId);
        $principale = array_filter($imagini, static fn($i): bool => $i->principala);
        $this->assertCount(1, $principale);
        $this->assertSame($b->id, array_values($principale)[0]->id);
        $this->assertSame($b->id, $imagini[0]->id, 'Principala apare prima');
        $this->assertNotSame($a->id, $b->id);
    }

    public function testNumeleOriginalEsteCuratatDeCaleSiCaractereDeControl(): void
    {
        $imagine = $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png(), "../../etc/pa\x00sswd.png"), null, false);

        $this->assertSame('passwd.png', $imagine->numeOriginal);
    }

    public function testStergereaFisierului(): void
    {
        $imagine = $this->upload->salveaza($this->exponatId, $this->app->fisierIncarcat(TestApp::png()), null, false);
        $cale = (string) $this->upload->cale($imagine->fisier);

        $this->upload->stergeFisier($imagine->fisier);

        $this->assertFileDoesNotExist($cale);
    }

    public function testCaleaSiStergereaRefuzaNumeleNesigure(): void
    {
        foreach (['../../../etc/passwd', '..%2f..', 'abc.php', str_repeat('a', 32) . '.php', ''] as $nume) {
            $this->assertNull($this->upload->cale($nume), $nume);
        }
        $this->upload->stergeFisier('../../../etc/passwd'); // nu are voie să iasă din director și nu aruncă
        $this->addToAssertionCount(1);
    }
}
