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
    Route::post('/security/{driver}', [SignIn::class, 'configure'])->middleware('throttle:10,1');
    Route::delete('/identity/{driver}', [SignIn::class, 'unlink']);
    Route::post('/identity/{driver}', [SignIn::class, 'start']);
});
Route::post('/sso/{driver}', [SignIn::class, 'start'])->middleware(['guest', 'throttle:15,1']);
Route::get('/sso/{driver}/callback', [SignIn::class, 'callback'])->middleware('throttle:20,1');
Route::middleware('auth')->group(function () {
    Route::get('/notifications', [Preferences::class, 'notifications']);
    Route::post('/notifications', [Preferences::class, 'subscribe'])->middleware('throttle:15,1');
    Route::post('/notifications/{id}/monitors', [Preferences::class, 'monitors']);
    Route::delete('/notifications/{id}', [Preferences::class, 'remove']);
    Route::post('/notifications/{id}/test', [Preferences::class, 'test'])->middleware('throttle:5,1');
});
Route::view('/{project}/settings', 'home')->whereNumber('project')->middleware('auth')->name('project.settings');
Route::view('/{project}/pipeline', 'pipeline')->whereNumber('project')->middleware('auth')->name('pipeline');

Route::middleware('auth')->group(function () {
    Route::view('/profile', 'account.profile');
    Route::get('/admin', [Administration::class, 'index']);
    Route::post('/admin/invitations', [Administration::class, 'invite'])->middleware('throttle:10,1');
    Route::delete('/admin/invitations/{id}', [Administration::class, 'revoke']);
    Route::get('/admin/sso', function () {
        abort_unless(auth()->user()->admin, 403);

        return view('account.sso', ['providers' => DB::table('providers')->get(['driver', 'client', 'issuer', 'enabled'])->keyBy('driver')]);
    })->middleware('password.confirm');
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

Route::middleware(['auth', 'password.confirm'])->prefix('admin/security')->controller(\App\Http\Controllers\SecurityCenter::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'save');
    Route::delete('/sessions/{reference}', 'revoke')->middleware('throttle:30,1');
});

Route::view('/{project}/ops/{tab}', 'operations')->whereNumber('project')
    ->whereIn('tab', ['tail','monitors','releases','volume'])->middleware('auth');

Route::middleware(['auth', 'password.confirm'])->prefix('admin/tickets')->controller(\App\Http\Controllers\Connectors::class)->group(function () {
    Route::get('/', 'index');
    Route::post('/', 'save')->middleware('throttle:10,1');
    Route::delete('/{id}', 'remove');
});

Route::middleware('auth')->group(function () {
    Route::view('/inbox', 'inbox');
    Route::get('/admin/health', [App\Http\Controllers\Observability::class, 'health']);
    Route::get('/{project}/diagnostics', [App\Http\Controllers\Observability::class, 'diagnostics'])->whereNumber('project');
    Route::view('/{project}/incidents', 'home')->whereNumber('project')->name('project.incidents');
});

Route::middleware(['auth', 'password.confirm'])->prefix('admin')->controller(App\Http\Controllers\Directory::class)->group(function () {
    Route::get('/users/{id}', 'users')->whereNumber('id');
    Route::post('/users/{id}', 'change')->whereNumber('id');
    Route::get('/applications', 'applications');
    Route::post('/applications/{id}', 'update')->whereNumber('id');
    Route::delete('/applications/{id}', 'destroy')->whereNumber('id');
});

Route::middleware(['auth','password.confirm'])->group(function () {
    Route::get('/admin/tools', [App\Http\Controllers\Tools::class,'index']);
    Route::post('/admin/tools', [App\Http\Controllers\Tools::class,'save'])->middleware('throttle:12,1,tools');
});

Route::middleware(['auth','password.confirm'])->prefix('{project}/data')->where(['project'=>'[0-9]+'])->controller(App\Http\Controllers\ReadData::class)->group(function(){
    Route::get('/', 'index');
    Route::post('/tokens','issue')->middleware('throttle:10,1,issue');
    Route::delete('/tokens/{id}','revoke')->whereNumber('id');
    Route::get('/export/{format}','download')->whereIn('format',['csv','json','ndjson'])->middleware('throttle:5,1,download');
});
Route::post('profile/dashboard',function(Request $request){
    $widgets=$request->validate(['widgets'=>'required|array|min:1|max:5','widgets.*'=>'in:events,incidents,active,errors,chart'])['widgets'];
    DB::table('users')->where('id',auth()->id())->update(['dashboard'=>json_encode(array_values(array_unique($widgets)))]);
    return back()->with('toast',__('Saved'));
})->middleware('auth');

Route::middleware(['auth', 'password.confirm'])->group(function () {
    Route::get('/admin/agents', [App\Http\Controllers\Agents::class, 'index']);
    Route::post('/admin/agents', [App\Http\Controllers\Agents::class, 'save'])->middleware('throttle:60,1,agents');
});

Route::middleware(['auth', 'password.confirm'])->group(function () {
    Route::post('/admin/agents/deploy', [App\Http\Controllers\AgentControl::class,'deploy'])->middleware('throttle:30,1,deploy');
    Route::post('/{project}/agents', [App\Http\Controllers\AgentControl::class,'control'])->whereNumber('project')->middleware('throttle:60,1,collectors');
});
Route::get('/{project}/agents', [App\Http\Controllers\AgentControl::class,'index'])->whereNumber('project')->middleware('auth');
