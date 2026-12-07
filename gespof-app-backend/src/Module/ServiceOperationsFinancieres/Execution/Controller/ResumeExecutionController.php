<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ResumeExecutionService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/execution/resume/productions')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ResumeExecutionController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ResumeExecutionService $resumeExecutionService,
    ) {
    }

    #[Route('', name: 'sof_resume_exec_lancer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function lancer(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        return $this->run(function () use ($request, $plage) {
            $body = json_decode($request->getContent() ?: '{}', true);
            if (!\is_array($body)) {
                $body = [];
            }
            $exercice = (int) ($body['exercice'] ?? ($plage?->fin->format('Y') ?? date('Y')));
            $dateIso = (string) ($body['date_valeur'] ?? $plage?->finIso() ?? date('Y-m-d'));
            $date = \DateTimeImmutable::createFromFormat('Y-m-d', substr($dateIso, 0, 10))
                ?: new \DateTimeImmutable('today');
            $user = $this->getUser();

            return new JsonResponse(
                $this->resumeExecutionService->lancer(
                    $exercice,
                    $date,
                    (int) ($body['exec_production_id'] ?? 0),
                    (int) ($body['rap_production_id'] ?? 0),
                    $body['options'] ?? [],
                    $user instanceof Utilisateur ? $user : null,
                ),
                Response::HTTP_ACCEPTED,
            );
        });
    }

    #[Route('/historique', name: 'sof_resume_exec_historique', methods: ['GET'])]
    public function historique(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        return $this->run(function () use ($request, $plage) {
            $exercice = (int) ($request->query->get('exercice') ?? 0);
            if ($exercice < 2000 && $plage instanceof PlageDates) {
                $exercice = (int) $plage->fin->format('Y');
            }

            return new JsonResponse([
                'productions' => $this->resumeExecutionService->historique($exercice),
            ]);
        });
    }

    #[Route('/{id}', name: 'sof_resume_exec_obtenir', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function obtenir(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->resumeExecutionService->obtenir($id)));
    }

    #[Route('/{id}/telecharger', name: 'sof_resume_exec_dl', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function telecharger(int $id): Response
    {
        return $this->run(function () use ($id) {
            $f = $this->resumeExecutionService->telecharger($id);
            $resp = new BinaryFileResponse($f['chemin']);
            $resp->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $f['nom']);

            return $resp;
        });
    }

    #[Route('/{id}', name: 'sof_resume_exec_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimer(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->resumeExecutionService->supprimer($id)));
    }
}
