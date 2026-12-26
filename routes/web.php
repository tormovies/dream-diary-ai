<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [\App\Http\Controllers\HomeController::class, 'index'])->name('home');

Route::get('/obratnaya-svyaz', [\App\Http\Controllers\FeedbackController::class, 'index'])->name('feedback.index');
Route::post('/obratnaya-svyaz', [\App\Http\Controllers\FeedbackController::class, 'store'])
    ->middleware('throttle:8,10')
    ->name('feedback.store');

Route::get('/politika-personalnyh-dannyh', [\App\Http\Controllers\LegalController::class, 'personalData'])
    ->name('legal.personal-data');
Route::get('/politika-cookie', [\App\Http\Controllers\LegalController::class, 'cookies'])
    ->name('legal.cookies');
Route::get('/polzovatelskoe-soglashenie', [\App\Http\Controllers\LegalController::class, 'terms'])
    ->name('legal.terms');

Route::post('/consent', [\App\Http\Controllers\CookieConsentController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('consent.store');

// Публичные дневники (без авторизации)
Route::get('/diary/{publicLink}', [\App\Http\Controllers\DiaryController::class, 'public'])->name('diary.public');

// 301 редирект со старого формата /diaries/{id} на новый /diary/{public_link}
Route::get('/diaries/{id}', function ($id) {
    $user = \App\Models\User::find($id);
    if (! $user || ! $user->public_link) {
        abort(404);
    }

    return redirect()->route('diary.public', ['publicLink' => $user->public_link], 301);
})->where('id', '[0-9]+');

// Публичные профили
Route::get('/users/{user}', [\App\Http\Controllers\UserController::class, 'profile'])->name('users.profile');

// Лента активности (доступна всем)
Route::get('/activity', [\App\Http\Controllers\ActivityController::class, 'index'])->name('activity.index');

// Анализатор снов (доступен всем)
Route::get('/tolkovanie-snov', [\App\Http\Controllers\DreamAnalyzerController::class, 'create'])->name('dream-analyzer.create');
Route::post('/tolkovanie-snov', [\App\Http\Controllers\DreamAnalyzerController::class, 'store'])
    ->middleware('throttle-analyzer')
    ->name('dream-analyzer.store');
Route::post('/tolkovanie-snov/{hash}/process', [\App\Http\Controllers\DreamAnalyzerController::class, 'processAnalysis'])->name('dream-analyzer.process');
Route::get('/tolkovanie-snov/{hash}/status', [\App\Http\Controllers\DreamAnalyzerController::class, 'status'])->name('dream-analyzer.status');
Route::post('/tolkovanie-snov/{hash}/retry', [\App\Http\Controllers\DreamAnalyzerController::class, 'retry'])->name('dream-analyzer.retry');
Route::get('/tolkovanie-snov/{hash}', [\App\Http\Controllers\DreamAnalyzerController::class, 'show'])->name('dream-analyzer.show');

// Поиск отчетов (доступен всем)
Route::get('/search', [\App\Http\Controllers\ReportController::class, 'search'])->name('reports.search');

// Статьи и инструкции (доступны всем)
Route::get('/guide', [\App\Http\Controllers\ArticleController::class, 'guideIndex'])->name('guide.index');
Route::get('/guide/{slug}', [\App\Http\Controllers\ArticleController::class, 'guideShow'])->name('guide.show');
Route::get('/articles', [\App\Http\Controllers\ArticleController::class, 'articlesIndex'])->name('articles.index');
Route::get('/articles/{slug}', [\App\Http\Controllers\ArticleController::class, 'articleShow'])->name('articles.show');
Route::get('/symbol', [\App\Http\Controllers\ArticleController::class, 'symbolIndex'])->name('symbol.index');
Route::get('/symbol/{slug}', [\App\Http\Controllers\ArticleController::class, 'symbolShow'])->name('symbol.show');

// Просмотр анализа отчета (доступен всем, проверка прав через Policy)
Route::get('/reports/{report}/analysis', [\App\Http\Controllers\ReportController::class, 'showAnalysis'])->name('reports.analysis');

Route::get('/dashboard', [\App\Http\Controllers\ReportController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/moi-tolkovaniya', [\App\Http\Controllers\MyDreamInterpretationsController::class, 'index'])->name('dream-interpretations.index');
    Route::get('/moi-tolkovaniya/{hash}/v-dnevnik', [\App\Http\Controllers\MyDreamInterpretationsController::class, 'transferCreate'])
        ->where('hash', '[A-Za-z0-9]{16,64}')
        ->name('dream-interpretations.transfer');
    Route::post('/moi-tolkovaniya/{hash}/v-dnevnik', [\App\Http\Controllers\MyDreamInterpretationsController::class, 'transferStore'])
        ->where('hash', '[A-Za-z0-9]{16,64}')
        ->name('dream-interpretations.transfer.store');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Отчеты (кроме show, который публичный)
    Route::resource('reports', \App\Http\Controllers\ReportController::class)->except(['index', 'show']); // index теперь на dashboard
    Route::post('/reports/{report}/publish', [\App\Http\Controllers\ReportController::class, 'publish'])->name('reports.publish');
    Route::post('/reports/{report}/unpublish', [\App\Http\Controllers\ReportController::class, 'unpublish'])->name('reports.unpublish');

    // Анализ отчётов (создание и управление - только для авторизованных)
    Route::post('/reports/{report}/analyze', [\App\Http\Controllers\ReportController::class, 'analyze'])->name('reports.analyze');
    Route::post('/reports/{report}/analysis/process', [\App\Http\Controllers\ReportController::class, 'processAnalysis'])->name('reports.analysis.process');
    Route::post('/reports/{report}/analysis/retry', [\App\Http\Controllers\ReportController::class, 'retryAnalysis'])->name('reports.analysis.retry');
    Route::delete('/reports/{report}/analysis', [\App\Http\Controllers\ReportController::class, 'detachAnalysis'])->name('reports.analysis.detach');

    // Редирект со старой страницы отчетов на dashboard
    Route::get('/reports', function () {
        return redirect()->route('dashboard');
    })->name('reports.index');

    // Теги (автодополнение)
    Route::get('/tags/autocomplete', [\App\Http\Controllers\TagController::class, 'autocomplete'])->name('tags.autocomplete');

    // Друзья
    Route::post('/friends', [\App\Http\Controllers\FriendshipController::class, 'store'])->name('friends.store');
    Route::post('/friends/{friendship}/accept', [\App\Http\Controllers\FriendshipController::class, 'accept'])->name('friends.accept');
    Route::post('/friends/{friendship}/reject', [\App\Http\Controllers\FriendshipController::class, 'reject'])->name('friends.reject');
    Route::delete('/friends/{friendship}', [\App\Http\Controllers\FriendshipController::class, 'destroy'])->name('friends.destroy');

    // Дневники
    Route::get('/diary/user/{user}', [\App\Http\Controllers\DiaryController::class, 'show'])->name('diary.show');

    // Комментарии
    Route::post('/reports/{report}/comments', [\App\Http\Controllers\CommentController::class, 'store'])->name('comments.store');
    Route::delete('/comments/{comment}', [\App\Http\Controllers\CommentController::class, 'destroy'])->name('comments.destroy');

    // Поиск пользователей
    Route::get('/users', [\App\Http\Controllers\UserController::class, 'search'])->name('users.search');

    // Статистика
    Route::get('/statistics', [\App\Http\Controllers\StatisticsController::class, 'index'])->name('statistics.index');

    // Переключение темы
    Route::post('/theme/toggle', function (\Illuminate\Http\Request $request) {
        $user = auth()->user();
        if ($user) {
            $user->theme = $request->theme;
            $user->save();
        }

        return response()->json(['success' => true]);
    })->name('theme.toggle');

    // Уведомления
    Route::get('/notifications', [\App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [\App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [\App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::get('/notifications/unread-count', [\App\Http\Controllers\NotificationController::class, 'unreadCount'])->name('notifications.unread-count');

    // Админ-панель
    Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [\App\Http\Controllers\AdminController::class, 'users'])->name('users');
        Route::post('/users/purge-bulk', [\App\Http\Controllers\AdminController::class, 'purgeUsersBulk'])->name('users.purge-bulk');
        Route::get('/users/{user}/edit', [\App\Http\Controllers\AdminController::class, 'editUser'])->name('users.edit');
        Route::patch('/users/{user}', [\App\Http\Controllers\AdminController::class, 'updateUser'])->name('users.update');
        Route::post('/users/{user}/ban', [\App\Http\Controllers\AdminController::class, 'banUser'])->name('users.ban');
        Route::post('/users/{user}/unban', [\App\Http\Controllers\AdminController::class, 'unbanUser'])->name('users.unban');
        Route::post('/users/{user}/verify-email', [\App\Http\Controllers\AdminController::class, 'verifyUserEmail'])->name('users.verify-email');
        Route::post('/users/{user}/purge', [\App\Http\Controllers\AdminController::class, 'purgeUser'])->name('users.purge');
        Route::get('/blocked-emails', [\App\Http\Controllers\Admin\BlockedEmailController::class, 'index'])->name('blocked-emails.index');
        Route::get('/blocked-ips', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'index'])->name('blocked-ips.index');
        Route::get('/blocked-ips/monitor', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'monitor'])->name('blocked-ips.monitor');
        Route::post('/blocked-ips', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'store'])->name('blocked-ips.store');
        Route::post('/blocked-ips/{blockedIp}/toggle', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'toggle'])->name('blocked-ips.toggle');
        Route::delete('/blocked-ips/{blockedIp}', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'destroy'])->name('blocked-ips.destroy');
        Route::post('/blocked-ips/countries', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'storeCountry'])->name('blocked-ips.countries.store');
        Route::post('/blocked-ips/countries/{blockedCountry}/toggle', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'toggleCountry'])->name('blocked-ips.countries.toggle');
        Route::post('/blocked-ips/countries/{blockedCountry}/mode', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'toggleCountryMode'])->name('blocked-ips.countries.mode');
        Route::delete('/blocked-ips/countries/{blockedCountry}', [\App\Http\Controllers\Admin\AdminBlockedIpController::class, 'destroyCountry'])->name('blocked-ips.countries.destroy');
        Route::get('/reports', [\App\Http\Controllers\AdminController::class, 'reports'])->name('reports');
        Route::get('/comments', [\App\Http\Controllers\AdminController::class, 'comments'])->name('comments');
        Route::delete('/comments/{comment}', [\App\Http\Controllers\AdminController::class, 'deleteComment'])->name('comments.destroy');
        Route::get('/interpretations', [\App\Http\Controllers\AdminController::class, 'interpretations'])->name('interpretations');
        Route::delete('/interpretations/{interpretation}', [\App\Http\Controllers\AdminController::class, 'deleteInterpretation'])->name('interpretations.delete');
        Route::get('/entities', [\App\Http\Controllers\AdminController::class, 'entities'])->name('entities');
        Route::get('/entities/compare', [\App\Http\Controllers\AdminController::class, 'entitiesCompare'])->name('entities.compare');
        Route::get('/entities/dynamics', [\App\Http\Controllers\AdminController::class, 'entitiesDynamics'])->name('entities.dynamics');
        Route::get('/entities/export', [\App\Http\Controllers\AdminController::class, 'entitiesExport'])->name('entities.export');
        Route::get('/entities/groups', [\App\Http\Controllers\AdminController::class, 'entityGroupsIndex'])->name('entities.groups.index');
        Route::get('/entities/groups/export', [\App\Http\Controllers\AdminController::class, 'entityGroupsExport'])->name('entities.groups.export');
        Route::post('/entities/groups', [\App\Http\Controllers\AdminController::class, 'entityGroupsStore'])->name('entities.groups.store');
        Route::get('/entities/groups/{entity_group}', [\App\Http\Controllers\AdminController::class, 'entityGroupEdit'])->name('entities.groups.edit');
        Route::patch('/entities/groups/{entity_group}', [\App\Http\Controllers\AdminController::class, 'entityGroupUpdate'])->name('entities.groups.update');
        Route::post('/entities/groups/{entity_group}/request-symbol-page', [\App\Http\Controllers\AdminController::class, 'entityGroupRequestSymbolPage'])->name('entities.groups.request-symbol-page');
        Route::delete('/entities/groups/{entity_group}', [\App\Http\Controllers\AdminController::class, 'entityGroupDestroy'])->name('entities.groups.destroy');
        Route::post('/entities/groups/{entity_group}/mappings', [\App\Http\Controllers\AdminController::class, 'entityGroupAddMapping'])->name('entities.groups.mappings.store');
        Route::delete('/entities/groups/mappings/{mapping}', [\App\Http\Controllers\AdminController::class, 'entityGroupRemoveMapping'])->name('entities.groups.mappings.destroy');
        Route::post('/entities/add-to-group', [\App\Http\Controllers\AdminController::class, 'entitiesAddToGroup'])->name('entities.add-to-group');
        Route::post('/entities/bulk-add-to-group', [\App\Http\Controllers\AdminController::class, 'entitiesBulkAddToGroup'])->name('entities.bulk-add-to-group');
        Route::post('/entities/bulk-create-group', [\App\Http\Controllers\AdminController::class, 'entitiesBulkCreateGroup'])->name('entities.bulk-create-group');
        Route::post('/entities/create-group-from-entity', [\App\Http\Controllers\AdminController::class, 'entitiesCreateGroupFromEntity'])->name('entities.create-group-from-entity');
        Route::get('/settings', [\App\Http\Controllers\AdminController::class, 'settings'])->name('settings');
        Route::patch('/settings', [\App\Http\Controllers\AdminController::class, 'updateSettings'])->name('settings.update');
        Route::post('/maintenance/toggle', [\App\Http\Controllers\AdminController::class, 'toggleMaintenance'])->name('maintenance.toggle');
        Route::get('/ad', [\App\Http\Controllers\AdminController::class, 'ad'])->name('ad');
        Route::patch('/ad', [\App\Http\Controllers\AdminController::class, 'updateAd'])->name('ad.update');

        // SEO управление
        Route::get('seo/yandex', [\App\Http\Controllers\Admin\YandexSeoController::class, 'index'])->name('seo.yandex.index');
        Route::get('seo/yandex/pages/{page}', [\App\Http\Controllers\Admin\YandexSeoController::class, 'detail'])->whereNumber('page')->name('seo.yandex.detail');
        Route::post('seo/yandex/pages/{page}/suggestions', [\App\Http\Controllers\Admin\YandexSeoController::class, 'suggestions'])->whereNumber('page')->middleware('throttle:6,1')->name('seo.yandex.suggestions');
        Route::patch('seo/yandex/pages/{page}', [\App\Http\Controllers\Admin\YandexSeoController::class, 'save'])->whereNumber('page')->name('seo.yandex.save');
        Route::post('seo/yandex/connect', [\App\Http\Controllers\Admin\YandexSeoController::class, 'connect'])->middleware('throttle:6,1')->name('seo.yandex.connect');
        Route::post('seo/yandex/settings', [\App\Http\Controllers\Admin\YandexSeoController::class, 'settings'])->name('seo.yandex.settings');
        Route::post('seo/yandex/tasks/{task}/recover', [\App\Http\Controllers\Admin\YandexSeoController::class, 'recover'])->whereNumber('task')->name('seo.yandex.recover');
        Route::resource('seo', \App\Http\Controllers\Admin\SeoController::class)->except(['show']);
        Route::get('/seo/sitemap', [\App\Http\Controllers\Admin\SeoController::class, 'sitemap'])->name('seo.sitemap');
        Route::post('/seo/sitemap/settings', [\App\Http\Controllers\Admin\SeoController::class, 'updateSitemapSettings'])->name('seo.sitemap.settings');
        Route::post('/seo/sitemap/clear-cache', [\App\Http\Controllers\Admin\SeoController::class, 'clearSitemapCache'])->name('seo.sitemap.clear-cache');

        // 301 редиректы (из БД)
        Route::get('seo/redirects', [\App\Http\Controllers\Admin\RedirectController::class, 'index'])->name('seo.redirects.index');
        Route::get('seo/redirects/create', [\App\Http\Controllers\Admin\RedirectController::class, 'create'])->name('seo.redirects.create');
        Route::post('seo/redirects', [\App\Http\Controllers\Admin\RedirectController::class, 'store'])->name('seo.redirects.store');
        Route::get('seo/redirects/{redirect}/edit', [\App\Http\Controllers\Admin\RedirectController::class, 'edit'])->name('seo.redirects.edit');
        Route::put('seo/redirects/{redirect}', [\App\Http\Controllers\Admin\RedirectController::class, 'update'])->name('seo.redirects.update');
        Route::delete('seo/redirects/{redirect}', [\App\Http\Controllers\Admin\RedirectController::class, 'destroy'])->name('seo.redirects.destroy');

        // 410 Gone (удалённые публичные URL)
        Route::get('seo/gone', [\App\Http\Controllers\Admin\SeoGoneUrlController::class, 'index'])->name('seo.gone.index');
        Route::get('seo/gone/create', [\App\Http\Controllers\Admin\SeoGoneUrlController::class, 'create'])->name('seo.gone.create');
        Route::post('seo/gone', [\App\Http\Controllers\Admin\SeoGoneUrlController::class, 'store'])->name('seo.gone.store');
        Route::delete('seo/gone/{gone}', [\App\Http\Controllers\Admin\SeoGoneUrlController::class, 'destroy'])->name('seo.gone.destroy');

        // Управление статьями
        Route::resource('articles', \App\Http\Controllers\Admin\ArticleController::class);
        Route::post('/articles/{article}/publish', [\App\Http\Controllers\Admin\ArticleController::class, 'publish'])->name('articles.publish');
        Route::post('/articles/{article}/unpublish', [\App\Http\Controllers\Admin\ArticleController::class, 'unpublish'])->name('articles.unpublish');
        Route::post('/articles/update-order', [\App\Http\Controllers\Admin\ArticleController::class, 'updateOrder'])->name('articles.update-order');
        Route::post('/articles/image-upload', [\App\Http\Controllers\Admin\ArticleController::class, 'uploadImage'])->name('articles.image-upload');
    });
});

// Публичный просмотр отчетов (доступен всем) - должен быть после resource маршрутов
Route::get('/reports/{report}', [\App\Http\Controllers\ReportController::class, 'show'])->name('reports.show');

// Sitemap (многостраничный)
Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemap-static.xml', [\App\Http\Controllers\SitemapController::class, 'static'])->name('sitemap.static');
Route::get('/sitemap-guides.xml', [\App\Http\Controllers\SitemapController::class, 'guides'])->name('sitemap.guides');
Route::get('/sitemap-articles.xml', [\App\Http\Controllers\SitemapController::class, 'articles'])->name('sitemap.articles');
Route::get('/sitemap-symbols.xml', [\App\Http\Controllers\SitemapController::class, 'symbols'])->name('sitemap.symbols');
Route::get('/sitemap-interpretations-{page}.xml', [\App\Http\Controllers\SitemapController::class, 'interpretations'])->name('sitemap.interpretations')->where('page', '[0-9]+');
Route::get('/sitemap-reports-{page}.xml', [\App\Http\Controllers\SitemapController::class, 'reports'])->name('sitemap.reports')->where('page', '[0-9]+');
Route::get('/sitemap-report-analyses-{page}.xml', [\App\Http\Controllers\SitemapController::class, 'reportAnalyses'])->name('sitemap.report-analyses')->where('page', '[0-9]+');

// Редиректы со старых URL дневника Tor
if (file_exists(__DIR__.'/redirects.php')) {
    require __DIR__.'/redirects.php';
}

require __DIR__.'/auth.php';
