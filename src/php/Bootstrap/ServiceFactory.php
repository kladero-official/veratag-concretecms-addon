<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Bootstrap;

use Concrete\Core\Application\Application;
use Concrete\Core\Database\Connection\Connection;
use Concrete\Core\Http\Client\Client;
use Psr\Log\LoggerInterface;
use VeraTag\Concrete\Admin\HostSetupService;
use VeraTag\Concrete\Backend\BackendErrorDescriber;
use VeraTag\Concrete\Backend\BackendCompatibilityService;
use VeraTag\Concrete\Backend\BackendHttpClient;
use VeraTag\Concrete\Contract\JsonDecoder;
use VeraTag\Concrete\Persistence\DisclosureRepository;
use VeraTag\Concrete\Persistence\SecretVault;
use VeraTag\Concrete\Persistence\SettingsRepository;
use VeraTag\Concrete\Push\PushConfigurationService;
use VeraTag\Concrete\Push\PushReceiver;
use VeraTag\Concrete\Push\PushRepository;
use VeraTag\Concrete\Reset\ConnectionResetService;
use VeraTag\Concrete\Serving\DisclosureComposer;
use VeraTag\Concrete\Serving\HtmlInjector;
use VeraTag\Concrete\Serving\LanguageResolver;
use VeraTag\Concrete\Sync\PullService;
use VeraTag\Concrete\Sync\RenderService;
use VeraTag\Concrete\Verification\VerificationResponder;

final readonly class ServiceFactory
{
    private Connection $db;
    private SettingsRepository $settings;
    private DisclosureRepository $disclosures;
    private BackendHttpClient $backend;
    private BackendErrorDescriber $errors;
    private JsonDecoder $decoder;

    public function __construct(private Application $app)
    {
        $this->db = $app->make('database')->connection();
        $this->decoder = new JsonDecoder();
        $this->settings = new SettingsRepository($this->db, new SecretVault());
        $this->disclosures = new DisclosureRepository($this->db, $this->decoder);
        $this->backend = new BackendHttpClient($app->make(Client::class), $this->settings);
        $this->errors = new BackendErrorDescriber();
    }

    public function settings(): SettingsRepository
    {
        return $this->settings;
    }

    public function backend(): BackendHttpClient
    {
        return $this->backend;
    }

    public function compatibility(): BackendCompatibilityService
    {
        return new BackendCompatibilityService($this->backend, $this->errors, $this->settings);
    }

    public function errors(): BackendErrorDescriber
    {
        return $this->errors;
    }

    public function disclosures(): DisclosureRepository
    {
        return $this->disclosures;
    }

    public function pull(): PullService
    {
        return new PullService($this->db, $this->settings, $this->disclosures, $this->backend, $this->errors, $this->decoder, $this->renderer());
    }

    public function renderer(): RenderService
    {
        return new RenderService($this->db, $this->disclosures, $this->settings, $this->backend, $this->errors);
    }

    public function pushConfiguration(): PushConfigurationService
    {
        return new PushConfigurationService($this->backend, $this->errors, $this->decoder, $this->settings);
    }

    public function pushRepository(): PushRepository
    {
        return new PushRepository($this->db, $this->disclosures, $this->settings);
    }

    public function reset(): ConnectionResetService
    {
        return new ConnectionResetService($this->db, $this->settings, $this->disclosures, $this->pushRepository(), $this->renderer(), $this->pushConfiguration());
    }

    public function push(): PushReceiver
    {
        return new PushReceiver($this->settings, $this->pushRepository(), $this->reset(), $this->renderer(), $this->decoder, $this->app->make(LoggerInterface::class));
    }

    public function verify(): VerificationResponder
    {
        return new VerificationResponder($this->settings);
    }

    public function host(): HostSetupService
    {
        return new HostSetupService($this->renderer(), $this->settings);
    }

    public function json(): JsonDecoder
    {
        return $this->decoder;
    }

    public function frontend(): HtmlInjector
    {
        return new HtmlInjector($this->renderer());
    }

    public function disclosureComposer(): DisclosureComposer
    {
        return new DisclosureComposer($this->disclosures, $this->settings, new LanguageResolver());
    }
}
