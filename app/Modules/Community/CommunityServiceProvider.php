<?php

declare(strict_types=1);

namespace App\Modules\Community;

use App\Modules\Community\Console\ProcessMeetingsCommand;
use App\Modules\Community\Console\ProcessPollsCommand;
use App\Modules\Community\Listeners\CreateDefaultMessageTemplates;
use App\Modules\Community\Models\Announcement;
use App\Modules\Community\Models\Document;
use App\Modules\Community\Models\Meeting;
use App\Modules\Community\Models\MessageTemplate;
use App\Modules\Community\Models\Poll;
use App\Modules\Community\Policies\AnnouncementPolicy;
use App\Modules\Community\Policies\DocumentPolicy;
use App\Modules\Community\Policies\MeetingPolicy;
use App\Modules\Community\Policies\MessageTemplatePolicy;
use App\Modules\Community\Policies\PollPolicy;
use App\Modules\Tenancy\Events\CondominiumCreated;
use App\Shared\Navigation\Navigation;
use App\Shared\Navigation\NavigationItem;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo Community: comunicados (I2), documentos (I3), mensajes para WhatsApp, votaciones (VT1) y
 * reuniones (MT1).
 */
final class CommunityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'community');

        Gate::policy(Announcement::class, AnnouncementPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(MessageTemplate::class, MessageTemplatePolicy::class);
        Gate::policy(Poll::class, PollPolicy::class);
        Gate::policy(Meeting::class, MeetingPolicy::class);

        Event::listen(CondominiumCreated::class, CreateDefaultMessageTemplates::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ProcessPollsCommand::class, ProcessMeetingsCommand::class]);
        }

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
        $navigation->add(new NavigationItem('community', __('Votaciones'), 'condominium.community.polls.index', 'vote', order: 22));
        $navigation->add(new NavigationItem('community', __('Reuniones'), 'condominium.community.meetings.index', 'video', order: 24));
        $navigation->add(new NavigationItem('community', __('Mensajes para WhatsApp'), 'condominium.community.messages.index', 'message-circle', order: 30));
    }
}
