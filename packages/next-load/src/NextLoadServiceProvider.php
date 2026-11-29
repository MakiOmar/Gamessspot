<?php

namespace GamesSpot\NextLoad;

use App\Contracts\GiftCardSupplier;
use GamesSpot\NextLoad\Console\Commands\NextLoadBalanceCommand;
use GamesSpot\NextLoad\Console\Commands\NextLoadPollCommand;
use GamesSpot\NextLoad\Console\Commands\NextLoadReconcileCommand;
use GamesSpot\NextLoad\Console\Commands\NextLoadSyncProductsCommand;
use GamesSpot\NextLoad\Http\Controllers\NextLoadController;
use GamesSpot\NextLoad\Http\Controllers\NextLoadDiagnosticsController;
use GamesSpot\NextLoad\Http\Controllers\NextLoadLinkController;
use GamesSpot\NextLoad\Http\Controllers\NextLoadOrderController;
use GamesSpot\NextLoad\Services\NextLoadGiftCardSupplier;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Next Load routes, views, commands, and the GiftCardSupplier binding.
 * Loaded only when gamessspot/next-load is required in the app composer.json.
 */
class NextLoadServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GiftCardSupplier::class, NextLoadGiftCardSupplier::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'next-load');
        // Keep historical view names (manager.next-load.*, emails.next-load-*) working.
        $this->app['view']->getFinder()->addLocation(__DIR__.'/../resources/views');

        $this->registerRoutes();
        $this->registerCommands();
        $this->registerSchedule();
    }

    private function registerRoutes(): void
    {
        Route::get('/nextload/diagnostics', NextLoadDiagnosticsController::class)
            ->middleware('throttle:6,1')
            ->name('nextload.diagnostics');

        Route::middleware(['web', 'auth:admin', 'can:manage-next-load'])
            ->prefix('manager/next-load')
            ->name('manager.next-load.')
            ->group(function () {
                Route::get('/', [NextLoadController::class, 'index'])->name('index');
                Route::post('/test', [NextLoadController::class, 'test'])->name('test');
                Route::post('/refresh-balance', [NextLoadController::class, 'refreshBalance'])->name('refresh-balance');
                Route::post('/sync-products', [NextLoadController::class, 'syncProducts'])->name('sync-products');
                Route::get('/products', [NextLoadController::class, 'products'])->name('products');

                Route::get('/links/new', [NextLoadLinkController::class, 'create'])->name('links.create');
                Route::get('/links/art-preview', [NextLoadLinkController::class, 'artPreview'])->name('links.art-preview');
                Route::post('/links', [NextLoadLinkController::class, 'store'])->name('links.store');
                Route::get('/links/{cardCategory}', [NextLoadLinkController::class, 'edit'])->whereNumber('cardCategory')->name('links.edit');
                Route::put('/links/{cardCategory}', [NextLoadLinkController::class, 'update'])->whereNumber('cardCategory')->name('links.update');
                Route::delete('/links/{cardCategory}', [NextLoadLinkController::class, 'destroy'])->whereNumber('cardCategory')->name('links.destroy');
                Route::post('/links/{cardCategory}/restock', [NextLoadLinkController::class, 'restock'])->whereNumber('cardCategory')->name('links.restock');

                Route::get('/orders', [NextLoadOrderController::class, 'index'])->name('orders.index');
                Route::get('/orders/{nextLoadOrder}', [NextLoadOrderController::class, 'show'])->whereNumber('nextLoadOrder')->name('orders.show');
                Route::post('/orders/{nextLoadOrder}/refresh', [NextLoadOrderController::class, 'refresh'])->whereNumber('nextLoadOrder')->name('orders.refresh');
                Route::post('/orders/{nextLoadOrder}/release', [NextLoadOrderController::class, 'release'])->whereNumber('nextLoadOrder')->name('orders.release');
                Route::post('/orders/{nextLoadOrder}/items/{item}/reveal', [NextLoadOrderController::class, 'reveal'])
                    ->whereNumber(['nextLoadOrder', 'item'])
                    ->middleware('throttle:30,1')
                    ->name('orders.reveal');
            });
    }

    private function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                NextLoadPollCommand::class,
                NextLoadBalanceCommand::class,
                NextLoadSyncProductsCommand::class,
                NextLoadReconcileCommand::class,
            ]);
        }
    }

    private function registerSchedule(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->app->booted(function () {
            Schedule::command('nextload:poll')->everyMinute()->withoutOverlapping();
            Schedule::command('nextload:balance')->everyFifteenMinutes()->withoutOverlapping();
            Schedule::command('nextload:sync-products')->hourly()->withoutOverlapping();
            Schedule::command('nextload:reconcile')->dailyAt('03:30')->withoutOverlapping();
        });
    }

}
