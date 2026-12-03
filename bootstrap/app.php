<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Herd (proxy HTTPS lokal untuk domain .test) terminate TLS lalu forward ke
        // Laravel lewat HTTP biasa di 127.0.0.1 -- tanpa trustProxies ini, Laravel TIDAK
        // PERNAH tahu request aslinya HTTPS (cuma baca header X-Forwarded-Proto kalau
        // proxy pengirimnya dipercaya), jadi route()/url() SELALU generate link http://
        // walaupun browser akses lewat https://. Efeknya: tombol "Cetak" (PDF, mis.
        // TagihanBrandPdfController/KwitansiPembayaranPdfController) di halaman yang
        // dibuka via https jadi mixed-content, dan Chrome BLOKIR download-nya ("Insecure
        // download blocked") -- ini akar masalah persis yang dilaporkan. 'at: *' aman di
        // sini karena proxy Herd selalu jalan di mesin lokal yang sama (127.0.0.1), tidak
        // pernah diakses dari luar.
        $middleware->trustProxies(at: '*');

        // Route bernama 'login' TIDAK PERNAH ada di app ini -- login cuma lewat panel
        // Filament ('admin'), yang route-nya bernama 'filament.admin.auth.login' (path
        // /admin/login), bukan 'login' polos. Tanpa ini, middleware 'auth' bawaan Laravel
        // (dipakai di route cetak PDF non-panel seperti TagihanBrandPdfController dkk di
        // routes/web.php) akan panggil route('login') saat user belum/tidak lagi login,
        // dan CRASH dengan RouteNotFoundException ("Route [login] not defined") alih-alih
        // redirect ramah ke halaman login -- ini akar masalah persis dari error yang
        // dilaporkan (muncul saat sesi login sudah habis/hilang, mis. gara-gara ganti
        // skema http->https barusan, lalu buka link cetak PDF langsung).
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
