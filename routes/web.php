<?php

use App\Http\Controllers\Administration;
use App\Http\Controllers\Preferences;
use App\Http\Controllers\SignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::view('/{project?}', 'home')->whereNumber('project')->middleware('auth')->name('home');

Route::post('language/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['fr', 'en']), 404);
    session(['locale' => $locale]);
    $request->user()?->forceFill(['locale' => $locale])->save();

    return back();
})->name('language');

Route::middleware(['auth', 'password.confirm'])->group(function () {
    Route::get('/security', [Preferences::class, 'security'])->name('security');
    Route::delete('/identity/{driver}', [SignIn::class, 'unlink']);
    Route::post('/identity/{driver}', [SignIn::class, 'start']);
});
Route::post('/sso/{driver}', [SignIn::class, 'start'])->middleware(['guest', 'throttle:15,1']);
Route::get('/sso/{driver}/callback', [SignIn::class, 'callback'])->middleware('throttle:20,1');
Route::middleware('auth')->group(function () {
    Route::view('/notifications', 'panel', ['screen'=>'notifications']);
    Route::post('/notifications/push', [\App\BrowserPush::class, 'register'])->middleware('throttle:10,1');
    Route::post('/notifications', [Preferences::class, 'subscribe'])->middleware('throttle:15,1');
    Route::post('/notifications/{id}/monitors', [Preferences::class, 'monitors']);
    Route::delete('/notifications/{id}', [Preferences::class, 'remove']);
    Route::post('/notifications/{id}/test', [Preferences::class, 'test'])->middleware('throttle:5,1');
});
Route::view('/{project}/settings', 'home')->whereNumber('project')->middleware('auth')->name('project.settings');
Route::view('/{project}/pipeline', 'pipeline')->whereNumber('project')->middleware('auth')->name('pipeline');
Route::view('/{project}/routing', 'routing')->whereNumber('project')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::post('/security/{driver}', [SignIn::class, 'configure'])->middleware('throttle:10,1');
    Route::view('/profile', 'panel', ['screen'=>'profile']);
    Route::view('/admin', 'panel', ['screen'=>'admin']);
    Route::post('/admin/invitations', [Administration::class, 'invite'])->middleware('throttle:10,1');
    Route::delete('/admin/invitations/{id}', [Administration::class, 'revoke']);
    Route::view('/admin/sso', 'panel', ['screen'=>'sso']);
    Route::get('/admin/storage/{project?}', function (?int $project = null) {
        abort_unless(auth()->user()->admin, 403);
        $projects = DB::table('projects')->orderBy('name')->get(['id', 'name']);
        $project ??= $projects->first()?->id;

        return view('account.storage', compact('projects', 'project'));
    })->whereNumber('project');
});
Route::middleware(['guest', 'throttle:20,1'])->group(function () {
    Route::get('/invite/{token}', [Administration::class, 'show']);
    Route::post('/invite/{token}', [Administration::class, 'accept']);
});
Route::view('/{project}/integrations/{stream}', 'integration')
    ->whereNumber(['project', 'stream'])->middleware('auth');

Route::middleware('auth')->prefix('admin/security')->controller(\App\Http\Controllers\SecurityCenter::class)->group(function () {
    Route::view('/', 'panel', ['screen'=>'center']);
    Route::post('/', 'save');
    Route::delete('/sessions/{reference}', 'revoke')->middleware('throttle:30,1');
});

Route::view('/{project}/ops/{tab}', 'operations')->whereNumber('project')
    ->whereIn('tab', ['tail','monitors','releases','volume'])->middleware('auth');

Route::middleware('auth')->prefix('admin/tickets')->controller(\App\Http\Controllers\Connectors::class)->group(function () {
    Route::view('/', 'panel', ['screen'=>'tickets']);
    Route::post('/', 'save')->middleware('throttle:10,1');
    Route::delete('/{id}', 'remove');
});

Route::middleware('auth')->group(function () {
    Route::view('/inbox', 'inbox');
    Route::view('/reports','reports.index');
    Route::get('/reports/export/{format}', \App\Http\Controllers\ReportExport::class)->whereIn('format',['html','pdf'])->middleware('throttle:10,1');
    Route::view('/admin/health', 'panel', ['screen'=>'health']);
    Route::view('/{project}/diagnostics', 'panel', ['screen'=>'diagnostics'])->whereNumber('project');
    Route::view('/{project}/incidents', 'home')->whereNumber('project')->name('project.incidents');
});

Route::middleware('auth')->prefix('admin')->controller(App\Http\Controllers\Directory::class)->group(function () {
    Route::view('/users/{id}', 'panel', ['screen'=>'user'])->whereNumber('id');
    Route::post('/users/{id}', 'change')->whereNumber('id');
    Route::view('/applications', 'panel', ['screen'=>'applications']);
    Route::post('/applications/{id}', 'update')->whereNumber('id');
    Route::delete('/applications/{id}', 'destroy')->whereNumber('id');
});

Route::middleware('auth')->group(function () {
    Route::view('/admin/portability', 'portability');
    Route::view('/admin/fleet', 'fleet-desk');
    Route::view('/admin/tools', 'panel', ['screen'=>'tools']);
    Route::post('/admin/tools', [App\Http\Controllers\Tools::class,'save'])->middleware('throttle:12,1,tools');
});

Route::middleware(['auth','password.confirm'])->prefix('{project}/data')->where(['project'=>'[0-9]+'])->controller(App\Http\Controllers\ReadData::class)->group(function(){
    Route::view('/', 'panel', ['screen'=>'data']);
    Route::post('/tokens','issue')->middleware('throttle:10,1,issue');
    Route::delete('/tokens/{id}','revoke')->whereNumber('id');
    Route::get('/export/{format}','download')->whereIn('format',['csv','json','ndjson'])->middleware('throttle:5,1,download');
});
Route::post('profile/dashboard',function(Request $request){
    app(Preferences::class)->widgets($request->input('widgets', []));
    return back()->with('toast',__('Saved'));
})->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::view('/admin/agents', 'panel', ['screen'=>'agents']);
    Route::post('/admin/agents', [App\Http\Controllers\Agents::class, 'save'])->middleware('throttle:60,1,agents');
    Route::post('/admin/agents/{agent}/preview', \App\SourcePreview::class)->whereNumber('agent')->middleware('throttle:50,1,preview');
});

Route::middleware('auth')->group(function () {
    Route::post('/admin/agents/deploy', [App\Http\Controllers\AgentControl::class,'deploy'])->middleware('throttle:30,1,deploy');
    Route::post('/{project}/agents', [App\Http\Controllers\AgentControl::class,'control'])->middleware('password.confirm')->whereNumber('project')->middleware('throttle:60,1,collectors');
});
Route::view('/{project}/agents', 'panel', ['screen'=>'project-agents'])->whereNumber('project')->middleware('auth');

Route::middleware(['auth','throttle:20,1,mcp-ui'])->controller(\App\Http\Controllers\McpClients::class)->group(function () {
    Route::post('/admin/security/mcp','create');
    Route::post('/admin/security/mcp/{client}','revoke')->whereUuid('client')->name('mcp.disable');
    Route::post('/profile/mcp/{client}','revoke')->whereUuid('client')->name('mcp.revoke');
});

Route::post('/admin/agents/{agent}/settings', [\App\AgentSettings::class, 'save'])
    ->whereNumber('agent')->middleware(['auth','throttle:30,1,agent-settings']);

Route::view('/{project}/insights', 'insights')->whereNumber('project')->middleware('auth');
Route::view('/{project}/investigation', 'investigation')->whereNumber('project')->middleware('auth');

Route::view('/admin/privacy', 'privacy')->middleware('auth');
Route::view('/{project}/privacy', 'privacy')->whereNumber('project')->middleware('auth');
Route::view('/{project}/intelligence', 'intelligence')->whereNumber('project')->middleware('auth');
Route::view('/{project}/pulse', 'pulse')->whereNumber('project')->middleware('auth');
