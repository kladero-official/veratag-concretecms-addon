<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Reset;

use Concrete\Core\Database\Connection\Connection;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Persistence\DisclosureRepository;
use VeraTag\Concrete\Persistence\SettingsRepository;
use VeraTag\Concrete\Push\PushConfigurationService;
use VeraTag\Concrete\Push\PushRepository;
use VeraTag\Concrete\Sync\RenderService;

final readonly class ConnectionResetService
{
    public function __construct(
        private Connection $db,
        private SettingsRepository $settings,
        private DisclosureRepository $disclosures,
        private PushRepository $push,
        private RenderService $renderer,
        private PushConfigurationService $remote
    ) {
    }

    public function resetLocal(): void
    {
        $this->db->beginTransaction();
        try {
            $this->disclosures->reset();
            $this->push->reset();
            $this->settings->reset();
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        $this->renderer->reset();
    }

    public function unregisterFromChannel(string $receiverUrl): array
    {
        $warning = null;
        try {
            $this->remote->remove($receiverUrl);
        } catch (ApiError $error) {
            $warning = $error->getMessage();
        }
        $this->resetLocal();
        return ['ok' => true, 'backendRemovalWarning' => $warning];
    }
}
