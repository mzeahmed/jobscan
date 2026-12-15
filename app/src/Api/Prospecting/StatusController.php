<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Config\ProspectingSettingsLoader;

/** `GET /api/v1/prospecting` — le module est-il actif et prêt ? Répond aussi quand il est désactivé. */
final class StatusController extends AbstractProspectingController
{
    public function __construct(private readonly ProspectingSettingsLoader $loader)
    {
    }

    #[Route(
        '/prospecting',
        name: 'api_prospecting_status',
        methods: ['GET']
    )]
    public function __invoke(): JsonResponse
    {
        $data = ['enabled' => $this->module->isEnabled(), 'sirene_key' => false, 'search' => null, 'settings_error' => null];

        if ($data['enabled']) {
            $data['sirene_key'] = $this->module->hasSireneKey();

            try {
                $settings = $this->loader->load();
                $data['search'] = $settings === null ? null : [
                    'point_reference' => $settings->pointReference,
                    'radius_km' => $settings->radiusKm,
                    'departments' => $settings->departments,
                    'naf_codes' => $settings->nafCodes,
                    'include_town_halls' => $settings->includeTownHalls,
                    'include_associations' => $settings->includeAssociations,
                ];
            } catch (InvalidSettingsException $e) {
                $data['settings_error'] = $e->getMessage();
            }
        }

        return $this->success($data, headers: ['Cache-Control' => 'no-store']);
    }
}
