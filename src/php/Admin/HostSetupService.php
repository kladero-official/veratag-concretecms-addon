<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Admin;

use VeraTag\Concrete\Persistence\SettingsRepository;
use VeraTag\Concrete\Sync\RenderService;

final readonly class HostSetupService
{
    public const SCHEDULED_RUN_SETTING = 'scheduled_run_at';

    /** Two of the 15-minute task ticks. */
    private const FRESH_SECONDS = 1800;

    public function __construct(private RenderService $renderer, private SettingsRepository $settings)
    {
    }

    public function status(): array
    {
        $key = getenv('VERATAG_STORAGE_KEY');
        $decoded = is_string($key) ? base64_decode($key, true) : false;
        $secretOk = is_string($decoded) && strlen($decoded) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
        $folder = $this->renderer->directory();
        $fileOk = is_dir($folder) && is_writable($folder);
        $lastRun = $this->settings->get(self::SCHEDULED_RUN_SETTING);
        $running = $lastRun !== null && ctype_digit($lastRun) && time() - (int) $lastRun <= self::FRESH_SECONDS;
        return [
            'title' => 'Extension setup',
            'checks' => [
                $this->check('storage_key', 'Storage encryption key', $secretOk ? 'ok' : 'action_required', $secretOk ? 'Key is present and 32 bytes.' : 'Configure a stable base64-encoded 32-byte VERATAG_STORAGE_KEY in both PHP environments.'),
                $this->check('scheduled_sync', 'Scheduled synchronization running', $running ? 'ok' : 'action_required', 'Done once the vera[tag] task ran within the last 30 minutes. Schedule it every 15 minutes under System & Settings > Automation > Tasks and run concrete/bin/concrete concrete:scheduler:run every minute.'),
                $this->check('renderer_dir', 'Writable renderer storage', $fileOk ? 'ok' : 'action_required', $fileOk ? 'Renderer storage exists and is writable.' : 'Allow PHP to create and write application/files/veratag/render-scripts.'),
            ],
            'actionLabel' => 'Recheck and repair package-owned setup',
            'actionRequired' => !$secretOk || !$running || !$fileOk,
        ];
    }

    public function repairPackageOwned(): array
    {
        $this->renderer->ensureDirectory();
        return $this->status();
    }

    private function check(string $id, string $label, string $state, string $detail): array
    {
        return ['id' => $id, 'label' => $label, 'state' => $state, 'detail' => $detail];
    }
}
