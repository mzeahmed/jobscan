<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Prospecting\ProspectingModule;
use App\Api\Shared\AbstractApiController;
use Symfony\Contracts\Service\Attribute\Required;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Module désactivé : ses routes n'existent pas (404). */
abstract class AbstractProspectingController extends AbstractApiController
{
    protected ProspectingModule $module;

    #[Required]
    public function setModule(ProspectingModule $module): void
    {
        $this->module = $module;
    }

    protected function requireModule(): void
    {
        if (!$this->module->isEnabled()) {
            throw new NotFoundHttpException();
        }
    }
}
