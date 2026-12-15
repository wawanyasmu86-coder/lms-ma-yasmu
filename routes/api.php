<?php

use App\Http\Controllers\StudentApi;
use Illuminate\Support\Facades\Route;

// The legacy APK endpoints carry offline grading keys.
if (config('school.hosted_web')) return;

Route::get('/health',[StudentApi::class,'health']);
Route::post('/student/login',[StudentApi::class,'login'])->middleware(\App\Http\Middleware\LoginThrottle::class);
Route::post('/pair',[StudentApi::class,'pair'])->middleware('throttle:15,1,api-pair');
Route::middleware('student.token')->group(function () {
    Route::post('/sync/upload',[StudentApi::class,'upload']);
    Route::get('/sync/download',[StudentApi::class,'download']);
    Route::get('/media/{id}',[StudentApi::class,'media'])->whereUuid('id');
    Route::get('/{collection}',[StudentApi::class,'collection'])
        ->whereIn('collection',['materials','assignments','messages','progress','diagnostic','formative','summative','remedial','journal']);
});
