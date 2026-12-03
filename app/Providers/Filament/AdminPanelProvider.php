<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\HtmlString;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->brandName('Derras')
            ->brandLogo(asset('images/logo.png'))
            ->brandLogoHeight('2.75rem')
            ->favicon(asset('images/favicon.png'))
            ->colors([
                'primary' => Color::Amber,
            ])
            // Urutan grup di sidebar dikunci manual di sini (bukan alfabetis) supaya alur kerja
            // "data master -> transaksi -> laporan" tampil runtut dari atas ke bawah.
            ->navigationGroups([
                NavigationGroup::make('Data Master'),
                NavigationGroup::make('Produksi & Pengiriman'),
                NavigationGroup::make('Pegawai Harian'),
                NavigationGroup::make('Laporan'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            // LaporanOverviewWidget (rekap Rekap Gaji/Rekap Pembayaran Vendor/Tagihan
            // Brand/Stok Artikel) ikut ke-discover otomatis dari folder ini.
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // Repeater dengan ->extraAttributes(['class' => 'fi-repeater-scroll']) dibatasi
            // tingginya lalu daftar kartunya bisa di-scroll sendiri (tombol "Tambah ..." di
            // bawah tetap terlihat, halaman tidak ikut memanjang). Dipakai di "Detail
            // Artikel" pada form Pengiriman. Angka max-height = kira-kira 3 kartu; ubah di
            // sini kalau mau lebih tinggi/pendek.
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): HtmlString => new HtmlString(<<<'HTML'
                    <style>
                        .fi-repeater-scroll .fi-fo-repeater-items {
                            max-height: 44rem;
                            overflow-y: auto;
                            padding: 0.25rem 0.5rem 0.25rem 0.25rem;
                            scrollbar-gutter: stable;
                        }
                    </style>
                    HTML),
            );
    }
}
