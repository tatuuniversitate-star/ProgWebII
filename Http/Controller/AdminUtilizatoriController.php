<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\Rol;
use App\Exception\ConflictException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\UtilizatorRepository;
use App\Service\UtilizatorService;

final class AdminUtilizatoriController extends Controller
{
    public function __construct(Context $ctx, private readonly UtilizatorRepository $utilizatori, private readonly UtilizatorService $serviciu)
    {
        parent::__construct($ctx);
    }

    public function index(Request $cerere): Response
    {
        $pagina = filter_var($cerere->query['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;

        return $this->randeaza($cerere, 'admin/utilizatori', [
            'titlu' => 'Utilizatori',
            'rezultat' => $this->utilizatori->pagina($pagina, 20),
            'roluri' => Rol::cases(),
        ]);
    }

    public function schimbaRol(Request $cerere, int $id): Response
    {
        $rol = Rol::tryFrom((string) ($cerere->post['rol'] ?? ''));
        if ($rol === null) {
            return $this->esec('/admin/utilizatori', 'Rolul ales nu este valid.');
        }
        try {
            $this->serviciu->schimbaRol($cerere->utilizator ?? throw new \LogicException(), $id, $rol);
        } catch (ConflictException $e) {
            return $this->esec('/admin/utilizatori', $e->getMessage());
        }

        return $this->succes('/admin/utilizatori', 'Rolul a fost actualizat.');
    }

    public function sterge(Request $cerere, int $id): Response
    {
        try {
            $this->serviciu->sterge($cerere->utilizator ?? throw new \LogicException(), $id);
        } catch (ConflictException $e) {
            return $this->esec('/admin/utilizatori', $e->getMessage());
        }

        return $this->succes('/admin/utilizatori', 'Contul a fost șters.');
    }
}
