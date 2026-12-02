<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Sync;

use Concrete\Core\Database\Connection\Connection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use VeraTag\Concrete\Backend\BackendErrorDescriber;
use VeraTag\Concrete\Backend\BackendHttpClient;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Domain\Dtos\BackendRequestDto;
use VeraTag\Concrete\Persistence\DisclosureRepository;
use VeraTag\Concrete\Persistence\SettingsRepository;

final readonly class RenderService
{
    /** Dot-separated segments ending in .js, such as renderer_v1.0.0.js; never a path or a hidden file. */
    private const FILE_PATTERN = '/^(?=.{1,150}$)[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\.js$/D';
    private const VERSION_PATTERN = '/^[a-zA-Z0-9._-]{1,64}$/D';

    public function __construct(
        private Connection $db,
        private DisclosureRepository $disclosures,
        private SettingsRepository $settings,
        private BackendHttpClient $backend,
        private BackendErrorDescriber $errors
    ) {
    }

    public function directory(): string
    {
        return DIR_APPLICATION . '/files/veratag/render-scripts';
    }

    public function ensureDirectory(): void
    {
        $dir = $this->directory();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new ApiError('veratag_cache_unavailable', 'Cannot create private renderer storage.', 503);
        }
        if (!is_writable($dir)) {
            throw new ApiError('veratag_cache_unavailable', 'Renderer storage is not writable.', 503);
        }
    }

    public function publicUrl(string $fileName, string $version): string
    {
        $this->validate($fileName, $version);
        $row = $this->db->fetchAssociative('SELECT version, lastOk FROM VeratagRenderFiles WHERE fileName = ?', [$fileName]);
        if (!is_array($row) || $row['version'] !== $version || (int) $row['lastOk'] !== 1 || !is_readable($this->directory() . '/' . $fileName)) {
            throw new ApiError('veratag_renderer_missing', 'Required renderer has not been cached successfully.', 503);
        }
        return '/veratag/assets/render-script/' . rawurlencode($fileName) . '?v=' . rawurlencode($version);
    }

    public static function isFileName(string $fileName): bool
    {
        return preg_match(self::FILE_PATTERN, $fileName) === 1;
    }

    public function readOnlyResponse(string $fileName, string $version): BinaryFileResponse
    {
        $this->validate($fileName, $version);
        if (!preg_match(self::FILE_PATTERN, $fileName)) {
            throw new ApiError('veratag_renderer_not_found', 'Renderer not found.', 404);
        }
        $row = $this->db->fetchAssociative('SELECT version, lastOk FROM VeratagRenderFiles WHERE fileName = ?', [$fileName]);
        $file = $this->directory() . '/' . $fileName;
        if (!is_array($row) || $row['version'] !== $version || (int) $row['lastOk'] !== 1 || !is_file($file) || !is_readable($file)) {
            throw new ApiError('veratag_renderer_not_found', 'Renderer not found.', 404);
        }
        $response = new BinaryFileResponse($file);
        $response->headers->set('Content-Type', 'application/javascript; charset=utf-8');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'public, max-age=300');
        return $response;
    }

    public function reconcileRequired(): array
    {
        $required = [];
        $snapshot = $this->disclosures->snapshot();
        if (!is_array($snapshot['placements']) && !$snapshot['placements'] instanceof \stdClass) {
            throw new ApiError('veratag_invalid_snapshot', 'Stored placements have an invalid shape.', 500);
        }
        foreach ($snapshot['placements'] as $entry) {
            if (!is_array($entry) || !is_array($entry['renderScript'] ?? null)) {
                throw new ApiError('veratag_invalid_renderer', 'Stored renderer metadata is invalid.', 500);
            }
            $file = $entry['renderScript']['fileName'] ?? null;
            $version = $entry['renderScript']['scriptReleaseVersion'] ?? null;
            if (!is_string($file) || !is_string($version)) {
                throw new ApiError('veratag_invalid_renderer', 'Stored renderer identifier is invalid.', 500);
            }
            $this->validate($file, $version);
            if (isset($required[$file]) && $required[$file] !== $version) {
                throw new ApiError('veratag_renderer_conflict', 'One renderer filename has conflicting versions.', 500);
            }
            $required[$file] = $version;
        }
        // No longer referenced files and their status rows must not survive a snapshot change.
        $this->removeUnreferenced($required);
        $statuses = [];
        foreach ($required as $file => $version) {
            $row = $this->db->fetchAssociative('SELECT version, lastOk, lastError, lastFetch FROM VeratagRenderFiles WHERE fileName = ?', [$file]);
            $cached = is_array($row) && $row['version'] === $version && (int) $row['lastOk'] === 1 && is_file($this->directory() . '/' . $file);
            if (!$cached) {
                try {
                    $this->fetch($file, $version);
                    $row = $this->db->fetchAssociative('SELECT version, lastOk, lastError, lastFetch FROM VeratagRenderFiles WHERE fileName = ?', [$file]);
                } catch (ApiError $error) {
                    $this->saveStatus($file, $version, false, $error->getMessage());
                    $row = $this->db->fetchAssociative('SELECT version, lastOk, lastError, lastFetch FROM VeratagRenderFiles WHERE fileName = ?', [$file]);
                }
            }
            $statuses[] = [
                'fileName' => $file,
                'requiredVersion' => $version,
                'cachedVersion' => is_array($row) && (int) $row['lastOk'] === 1 ? $row['version'] : null,
                'lastFetchOk' => is_array($row) && (int) $row['lastOk'] === 1,
                'lastFetchErrorMessage' => is_array($row) ? $row['lastError'] : null,
                'lastFetchAt' => is_array($row) ? $row['lastFetch'] : null,
            ];
        }
        $ok = !in_array(false, array_column($statuses, 'lastFetchOk'), true);
        return ['ok' => $ok, 'message' => $ok ? 'Required renderer versions are cached.' : 'One or more renderer downloads failed.', 'statuses' => $statuses];
    }

    public function status(): array
    {
        $statuses = [];
        $snapshot = $this->disclosures->snapshot();
        foreach ($snapshot['placements'] as $entry) {
            $file = $entry['renderScript']['fileName'] ?? null;
            $version = $entry['renderScript']['scriptReleaseVersion'] ?? null;
            if (!is_string($file) || !is_string($version)) {
                throw new ApiError('veratag_invalid_renderer', 'Stored renderer reference invalid.', 500);
            }
            $this->validate($file, $version);
            $row = $this->db->fetchAssociative('SELECT version, lastOk, lastError, lastFetch FROM VeratagRenderFiles WHERE fileName = ?', [$file]);
            $statuses[$file] = [
                'fileName' => $file,
                'requiredVersion' => $version,
                'cachedVersion' => is_array($row) && (int) $row['lastOk'] === 1 ? $row['version'] : null,
                'lastFetchOk' => is_array($row) && (int) $row['lastOk'] === 1,
                'lastFetchErrorMessage' => is_array($row) ? $row['lastError'] : null,
                'lastFetchAt' => is_array($row) ? $row['lastFetch'] : null,
            ];
        }
        $ok = !in_array(false, array_column($statuses, 'lastFetchOk'), true);
        return ['ok' => $ok, 'message' => $ok ? 'Renderer cache is current.' : 'Renderer cache needs synchronization.', 'statuses' => array_values($statuses)];
    }

    /** @param array<string, string> $required */
    private function removeUnreferenced(array $required): void
    {
        foreach ($this->db->fetchAllAssociative('SELECT fileName FROM VeratagRenderFiles') as $row) {
            $fileName = $row['fileName'] ?? null;
            if (!is_string($fileName) || !preg_match(self::FILE_PATTERN, $fileName)) {
                throw new ApiError('veratag_invalid_renderer', 'Stored renderer filename is invalid.', 500);
            }
            if (array_key_exists($fileName, $required)) {
                continue;
            }
            $path = $this->directory() . '/' . $fileName;
            if (is_link($path) || (is_file($path) && !unlink($path))) {
                throw new ApiError('veratag_renderer_cache_error', 'Could not remove obsolete renderer.', 500);
            }
            $this->db->executeStatement('DELETE FROM VeratagRenderFiles WHERE fileName = ?', [$fileName]);
        }
    }

    private function fetch(string $fileName, string $version): void
    {
        $this->ensureDirectory();
        $key = $this->settings->getPullApiKey();
        if ($key === null) {
            throw new ApiError('veratag_missing_pull_key', 'Connection key is missing.', 400);
        }
        $response = $this->backend->send(new BackendRequestDto('GET', '/cms-integrations/render-script?version=' . rawurlencode($version), $key));
        if (!$response->successful()) {
            throw new ApiError('veratag_renderer_download_failed', $this->errors->describe($response), 502);
        }
        if ($response->body === '' || strlen($response->body) > 1048576) {
            throw new ApiError('veratag_renderer_invalid_size', 'Renderer response is empty or exceeds 1 MiB.', 502);
        }
        $temporary = $this->directory() . '/.' . bin2hex(random_bytes(12)) . '.tmp';
        $written = file_put_contents($temporary, $response->body, LOCK_EX);
        if ($written !== strlen($response->body)) {
            throw new ApiError('veratag_renderer_cache_error', 'Unable to cache the renderer bytes.', 503);
        }
        chmod($temporary, 0600);
        if (!rename($temporary, $this->directory() . '/' . $fileName)) {
            throw new ApiError('veratag_renderer_cache_error', 'Could not publish cached renderer.', 503);
        }
        $this->saveStatus($fileName, $version, true, null);
    }

    private function saveStatus(string $file, string $version, bool $ok, ?string $error): void
    {
        $this->db->executeStatement('DELETE FROM VeratagRenderFiles WHERE fileName = ?', [$file]);
        $this->db->insert('VeratagRenderFiles', [
            'fileName' => $file, 'version' => $version, 'lastOk' => $ok ? 1 : 0,
            'lastError' => $error, 'lastFetch' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function validate(string $file, string $version): void
    {
        if (!preg_match(self::FILE_PATTERN, $file) || !preg_match(self::VERSION_PATTERN, $version)) {
            throw new ApiError('veratag_invalid_renderer', 'Invalid renderer filename or version.', 400);
        }
    }

    public function reset(): void
    {
        $this->db->executeStatement('DELETE FROM VeratagRenderFiles');
        if (is_dir($this->directory())) {
            foreach (glob($this->directory() . '/*.js') ?: [] as $path) {
                if (is_file($path) && !unlink($path)) {
                    throw new ApiError('veratag_cache_clear_failed', 'Failed to remove cached renderer.', 500);
                }
            }
        }
    }
}
