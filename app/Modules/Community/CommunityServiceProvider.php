<?php

declare(strict_types=1);

namespace App\Modules\Community;

use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Policies\AnnouncementPolicy;
use App\Modules\Community\Policies\DocumentPolicy;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Community: comunicados (I2) y documentos (I3).
 */
final class CommunityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group(__DIR__.'/Http/routes.php');
            Route::middleware(['api', 'auth:sanctum', 'throttle:api', 'condominium.api'])
                ->prefix('api/v1')->name('api.v1.')
                ->group(__DIR__.'/Http/api.php');
        }

        $navigation = $this->app->make(Navigation::class);
        $navigation->section('community', __('Comunidad'), order: 30);
        $navigation->add(new NavigationItem('community', __('Comunicados'), 'condominium.community.announcements.index', 'megaphone', order: 10));
        $navigation->add(new NavigationItem('community', __('Documentos'), 'condominium.community.documents.index', 'file-text', order: 20));
    }
}
