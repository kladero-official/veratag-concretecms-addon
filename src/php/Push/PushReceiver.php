<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Push;

use Psr\Log\LoggerInterface;
use VeraTag\Concrete\Contract\ApiError;
use VeraTag\Concrete\Contract\JsonDecoder;
use VeraTag\Concrete\Domain\Dtos\PushEnvelopeDto;
use VeraTag\Concrete\Domain\Enums\PushInstruction;
use VeraTag\Concrete\Persistence\SettingsRepository;
use VeraTag\Concrete\Reset\ConnectionResetService;
use VeraTag\Concrete\Sync\RenderService;

final readonly class PushReceiver
{
    public function __construct(
        private SettingsRepository $settings,
        private PushRepository $repository,
        private ConnectionResetService $reset,
        private RenderService $render,
        private JsonDecoder $decoder,
        private LoggerInterface $logger
    ) {
    }

    /** @return array{status: int, body: array<string, mixed>} */
    public function receive(string $rawBody, string $authorizationHeader): array
    {
        $instruction = '';
        $reference = null;
        try {
            if ($this->settings->get('push_enabled') !== '1') {
                throw new ApiError('veratag_push_api_disabled', 'Push synchronization is disabled.', 403);
            }
            $secret = $this->settings->getPushSecret();
            if ($secret === null || !hash_equals('Bearer ' . $secret, $authorizationHeader)) {
                throw new ApiError('veratag_push_api_unauthorized', 'Push authentication failed.', 401);
            }
            if (strlen($rawBody) > 1048576) {
                throw new ApiError('veratag_push_body_too_large', 'Push request exceeds 1 MiB.', 413);
            }
            $payload = PushEnvelopeDto::fromJsonObject($this->decoder->decodeObject($rawBody));
            $instruction = $payload->instruction->value;
            foreach (['configurationRef','placementRef','textTemplateRef','contentId','channelPublicId'] as $key) {
                if (is_string($payload->data[$key] ?? null)) {
                    $reference = $payload->data[$key];
                    break;
                }
            }
            if ($reference === null && is_string($payload->data['content']['contentId'] ?? null)) {
                $reference = $payload->data['content']['contentId'];
            }
            if ($payload->instruction === PushInstruction::CHANNEL_DELETE) {
                $this->reset->resetLocal();
            } else {
                $this->repository->apply($payload->instruction, $payload->data);
                if (
                    !in_array($payload->instruction, [
                    PushInstruction::CHANNEL_UPSERT,
                    PushInstruction::WEB_TEXT_TEMPLATE_UPSERT,
                    PushInstruction::WEB_TEXT_TEMPLATE_DELETE,
                    ], true)
                ) {
                    // Keep newly required renderer versions in sync with incoming disclosures.
                    $this->render->reconcileRequired();
                }
                $this->repository->appendReceipt($instruction, $reference, true, null);
                $this->settings->set('last_push_received', gmdate('c'));
            }
            return ['status' => 200, 'body' => ['ok' => true, 'instruction' => $instruction, 'ref' => $reference]];
        } catch (ApiError $error) {
            if ($instruction !== '') {
                $this->repository->appendReceipt($instruction, $reference, false, $error->getMessage());
            }
            return ['status' => $error->httpStatus, 'body' => ['ok' => false, 'instruction' => $instruction, 'ref' => $reference, 'message' => $error->getMessage()]];
        } catch (\Throwable $error) {
            $this->logger->error('vera[tag] push failed', ['exception' => $error::class]);
            if ($instruction !== '') {
                $this->repository->appendReceipt($instruction, $reference, false, 'Internal persistence failure.');
            }
            return ['status' => 500, 'body' => ['ok' => false, 'instruction' => $instruction, 'ref' => $reference, 'message' => 'Push could not be applied.']];
        }
    }
}
