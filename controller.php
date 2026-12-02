<?php

declare(strict_types=1);

namespace Concrete\Package\Veratag;

use Concrete\Core\Package\Package;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\Single as SinglePage;
use Concrete\Core\Command\Task\Manager as TaskManager;
use VeraTag\Concrete\Task\VeratagSynchronize;
use Symfony\Component\HttpFoundation\Request;
use VeraTag\Concrete\Admin\AdminApiController;
use VeraTag\Concrete\Bootstrap\OutputListener;
use VeraTag\Concrete\Bootstrap\PublicRoutes;
use VeraTag\Concrete\Bootstrap\ServiceFactory;

final class Controller extends Package
{
    protected $pkgHandle = 'veratag';
    protected $pkgVersion = '1.0.0';
    protected $appVersionRequired = '9.5.7';
    protected $pkgAutoloaderRegistries = ['src/php' => 'VeraTag\\Concrete'];
    protected $pkgDescription = 'Verified disclosure data, synchronization and visitor rendering for Concrete CMS.';
    protected $pkgName = 'vera[tag]';

    public function install()
    {
        $package = parent::install();
        foreach (['/dashboard/veratag', '/dashboard/veratag/content', '/dashboard/veratag/synchronization', '/dashboard/veratag/settings'] as $path) {
            SinglePage::add($path, $package);
        }
        // Concrete derives menu names from the path; the dashboard entry carries the product name instead.
        Page::getByPath('/dashboard/veratag')->update(['cName' => 'vera[tag]']);
        $this->installContentFile('tasks.xml');
        return $package;
    }

    public function upgrade()
    {
        parent::upgrade();
        $this->installContentFile('tasks.xml');
    }

    public function on_start()
    {
        $this->app->make(TaskManager::class)->extend('veratag_synchronize', static function (): VeratagSynchronize {
            return new VeratagSynchronize();
        });
        $services = new ServiceFactory($this->app);
        $public = new PublicRoutes($services);
        $admin = new AdminApiController($this->app, $services);
        $router = $this->app->make('router');
        $router->register('/veratag/v1/push-api/receive', static fn (Request $request) => $public->push($request))->setMethods(['POST']);
        $router->register('/.well-known/veratag-verify-{token}.txt', static fn (Request $request, string $token) => $public->verify($request, $token))->setMethods(['GET']);
        $router->register('/veratag/assets/render-script/{fileName}', static fn (Request $request, string $fileName) => $public->renderer($request, $fileName))->setMethods(['GET']);
        $router->register('/veratag/admin/v1/{endpoint}', static fn (Request $request, string $endpoint) => $admin->route($request, $endpoint))->setMethods(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])->setRequirements(['endpoint' => '.+']);
        $events = $this->app->make('director');
        $output = new OutputListener($services, $this->app->make(\Concrete\Core\Http\Request::class));
        $events->addListener('on_page_output', static function ($event) use ($output): void {
            $html = $event->getArgument('contents');
            if (is_string($html)) {
                $event->setArgument('contents', $output->transform($html));
            }
        });
    }
}
