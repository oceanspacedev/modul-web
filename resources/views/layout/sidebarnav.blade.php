@auth
<aside class="main-sidebar sidebar-light-primary">
    <a href="{{ auth()->user()->homeUrl() }}" class="brand-link">
        <img src="{{ asset('images/logo.svg') }}" alt="" class="brand-logo">
        <span class="brand-text">Modul</span>
    </a>
    <button type="button" class="sidebar-close d-lg-none" data-widget="pushmenu" data-auto-collapse-size="0" aria-label="Tutup menu">
        <i class="fas fa-times" aria-hidden="true"></i>
    </button>

    <div class="sidebar">
        <nav>
            <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
                <li class="nav-header">Menu</li>

                @can('open-dashboard')
                <li class="nav-item">
                    <a href="/dashboard" class="nav-link {{ ($active ?? '') === 'dashboard' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-th-large"></i>
                        <p>Dashboard</p>
                    </a>
                </li>
                @endcan

                <li class="nav-item">
                    <a href="{{ route('notifications.index') }}" class="nav-link {{ ($active ?? '') === 'notifications' ? 'active' : '' }}">
                        <i class="nav-icon far fa-bell"></i>
                        <p>
                            Notifikasi
                            <span class="right badge badge-primary" data-notification-count @if ($unreadNotificationCount === 0) hidden @endif>{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                        </p>
                    </a>
                </li>

                {{-- Bahan belajar yang berdiri sendiri: dikelompokkan supaya tidak terbaca sebagai urutan langkah. --}}
                @canany(['ViewAny:Video', 'ViewAny:Document'])
                <li class="nav-header">Pustaka</li>
                @endcanany

                @can('ViewAny:Video')
                <li class="nav-item">
                    <a href="/video" class="nav-link {{ ($active ?? '') === 'video' ? 'active' : '' }}">
                        <i class="nav-icon far fa-play-circle"></i>
                        <p>Video Materi</p>
                    </a>
                </li>
                @endcan

                @canany(['ViewAny:Document'])
                <li class="nav-item">
                    <a href="/document" class="nav-link {{ ($active ?? '') === 'document' ? 'active' : '' }}">
                        <i class="nav-icon far fa-file-alt"></i>
                        <p>Dokumen</p>
                    </a>
                </li>
                @endcanany

                @canany(['ViewAny:Training', 'View:MyTrainings', 'ViewAny:LearningModule', 'View:MyLearningModules'])
                <li class="nav-header">Kegiatan</li>
                @endcanany

                @canany(['ViewAny:Training', 'View:MyTrainings'])
                <li class="nav-item {{ (($active ?? '') === 'training' || request()->is('training*') || request()->is('my-trainings*')) ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon fas fa-chalkboard-teacher"></i>
                        <p>
                            Pelatihan
                            <i class="right fas fa-angle-left"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        @can('ViewAny:Training')
                        <li class="nav-item">
                            <a href="/training" class="nav-link {{ request()->is('training*') ? 'active' : '' }}">
                                <i class="fas fa-calendar-alt nav-icon"></i>
                                <p>Jadwal Pelatihan</p>
                            </a>
                        </li>
                        @endcan
                        @can('View:MyTrainings')
                        <li class="nav-item">
                            <a href="/my-trainings" class="nav-link {{ request()->is('my-trainings*') ? 'active' : '' }}">
                                <i class="fas fa-user-graduate nav-icon"></i>
                                <p>Pelatihan Saya</p>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endcanany

                @canany(['ViewAny:LearningModule', 'View:MyLearningModules'])
                <li class="nav-item {{ (($active ?? '') === 'learning-module' || request()->is('learning-module*') || request()->is('modul-saya*')) ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon fas fa-graduation-cap"></i>
                        <p>
                            Modul Belajar
                            <i class="right fas fa-angle-left"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        @can('ViewAny:LearningModule')
                        <li class="nav-item">
                            <a href="{{ route('learning-module.index') }}" class="nav-link {{ request()->is('learning-module*') ? 'active' : '' }}">
                                <i class="fas fa-tasks nav-icon"></i>
                                <p>Kelola Modul</p>
                            </a>
                        </li>
                        @endcan
                        @can('View:MyLearningModules')
                        <li class="nav-item">
                            <a href="{{ route('learning.index') }}" class="nav-link {{ request()->is('modul-saya*') ? 'active' : '' }}">
                                <i class="fas fa-book-reader nav-icon"></i>
                                <p>Modul Saya</p>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endcanany

                @canany(App\Http\Controllers\ScoreRecapController::PERMISSIONS)
                <li class="nav-header">Laporan</li>
                <li class="nav-item">
                    <a href="{{ route('score-recap.index') }}" class="nav-link {{ ($active ?? '') === 'score-recap' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-chart-line"></i>
                        <p>Rekap Nilai</p>
                    </a>
                </li>
                @endcanany

                <li class="nav-header">Dokumen</li>
                @can('Manage:OdReport')
                <li class="nav-item">
                    <a href="{{ route('document-category.index') }}" class="nav-link {{ ($active ?? '') === 'document-category' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-tags"></i>
                        <p>Kategori Dokumen</p>
                    </a>
                </li>
                @endcan
                <li class="nav-item">
                    <a href="{{ route('document-request.mine') }}" class="nav-link {{ ($active ?? '') === 'document-request' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-paper-plane"></i>
                        <p>Permintaan Dokumen</p>
                    </a>
                </li>
                @can('Access:OdReport')
                <li class="nav-item">
                    <a href="{{ route('od-report.requests.index') }}" class="nav-link {{ ($active ?? '') === 'od-requests' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-inbox"></i>
                        <p>Permintaan Masuk</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('document-builder.index') }}" class="nav-link {{ ($active ?? '') === 'document-builder' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-magic"></i>
                        <p>Dokumen Builder</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('od-report.documents.index') }}" class="nav-link {{ ($active ?? '') === 'od-documents' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-file-signature"></i>
                        <p>Approval Dokumen</p>
                    </a>
                </li>
                @endcan

                @can('Access:OdReport')
                <li class="nav-header">Report</li>
                @foreach ([
                    ['od-report.daily.index', 'od-daily', 'fas fa-edit', 'Daily Report'],
                    ['od-report.weekly', 'od-weekly', 'fas fa-calendar-week', 'Weekly Report'],
                    ['od-report.monthly', 'od-monthly', 'fas fa-calendar-alt', 'Monthly Report'],
                ] as [$route, $key, $icon, $label])
                <li class="nav-item">
                    <a href="{{ route($route) }}" class="nav-link {{ ($active ?? '') === $key ? 'active' : '' }}">
                        <i class="nav-icon {{ $icon }}"></i>
                        <p>{{ $label }}</p>
                    </a>
                </li>
                @endforeach
                @can('Manage:OdReport')
                <li class="nav-item">
                    <a href="{{ route('od-report.settings.index') }}" class="nav-link {{ ($active ?? '') === 'od-settings' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-cog"></i>
                        <p>Pengaturan</p>
                    </a>
                </li>
                @endcan
                @endcan

                @canany(['ViewAny:User', 'ViewAny:Role', ...App\Support\Access\PermissionCatalog::MASTER_DATA_MENUS])
                <li class="nav-header">Pengaturan</li>

                @can('ViewAny:User')
                <li class="nav-item">
                    <a href="/user" class="nav-link {{ request()->is('user*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-users"></i>
                        <p>User</p>
                    </a>
                </li>
                @endcan

                @can('ViewAny:Role')
                <li class="nav-item">
                    <a href="/roles" class="nav-link {{ request()->is('roles*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-user-shield"></i>
                        <p>Peran & Hak Akses</p>
                    </a>
                </li>
                @endcan

                @canany(App\Support\Access\PermissionCatalog::MASTER_DATA_MENUS)
                <li class="nav-item {{ (request()->is('area*') || request()->is('divisi*') || request()->is('position*') || request()->is('jabatan*') || request()->is('dokumentype*') || request()->is('application*')) ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon fas fa-database"></i>
                        <p>
                            Master Data
                            <i class="right fas fa-angle-left"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        @can('ViewAny:Area')
                        <li class="nav-item">
                            <a href="/area" class="nav-link {{ request()->is('area*') ? 'active' : '' }}">
                                <i class="fas fa-building nav-icon"></i>
                                <p>Area</p>
                            </a>
                        </li>
                        @endcan
                        @can('ViewAny:Divisi')
                        <li class="nav-item">
                            <a href="/divisi" class="nav-link {{ request()->is('divisi*') ? 'active' : '' }}">
                                <i class="fas fa-sitemap nav-icon"></i>
                                <p>Divisi</p>
                            </a>
                        </li>
                        @endcan
                        @can('ViewAny:Position')
                        <li class="nav-item">
                            <a href="/position" class="nav-link {{ request()->is('position*') ? 'active' : '' }}">
                                <i class="fas fa-briefcase nav-icon"></i>
                                <p>Posisi</p>
                            </a>
                        </li>
                        @endcan
                        @can('ViewAny:Jabatan')
                        <li class="nav-item">
                            <a href="/jabatan" class="nav-link {{ request()->is('jabatan*') ? 'active' : '' }}">
                                <i class="fas fa-id-badge nav-icon"></i>
                                <p>Jabatan</p>
                            </a>
                        </li>
                        @endcan
                        @can('ViewAny:DokumenType')
                        <li class="nav-item">
                            <a href="/dokumentype" class="nav-link {{ request()->is('dokumentype*') ? 'active' : '' }}">
                                <i class="fas fa-file-alt nav-icon"></i>
                                <p>Tipe Dokumen</p>
                            </a>
                        </li>
                        @endcan
                        @can('ViewAny:Application')
                        <li class="nav-item">
                            <a href="/application" class="nav-link {{ request()->is('application*') ? 'active' : '' }}">
                                <i class="fas fa-th-large nav-icon"></i>
                                <p>Aplikasi</p>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endcanany
                @endcanany

                @canany(['viewHorizon', 'viewLogViewer', 'manage-ai-settings', 'manage-helpdesk-settings'])
                <li class="nav-header">Sistem</li>

                @can('manage-ai-settings')
                <li class="nav-item">
                    <a href="{{ route('ai-settings.index') }}" class="nav-link {{ ($active ?? '') === 'ai-settings' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-robot"></i>
                        <p>Pengaturan AI</p>
                    </a>
                </li>
                @endcan

                @can('manage-helpdesk-settings')
                <li class="nav-item">
                    <a href="{{ route('helpdesk-settings.index') }}" class="nav-link {{ ($active ?? '') === 'helpdesk-settings' ? 'active' : '' }}">
                        <i class="nav-icon fas fa-plug"></i>
                        <p>Pengaturan Helpdesk</p>
                    </a>
                </li>
                @endcan

                @can('viewHorizon')
                <li class="nav-item">
                    <a href="{{ url(config('horizon.path', 'horizon')) }}" class="nav-link" target="_blank" rel="noopener">
                        <i class="nav-icon fas fa-layer-group"></i>
                        <p>
                            Horizon (Antrian)
                            <i class="right fas fa-external-link-alt"></i>
                        </p>
                    </a>
                </li>
                @endcan

                @can('viewLogViewer')
                <li class="nav-item">
                    <a href="{{ url(config('log-viewer.route_path', 'log-viewer')) }}" class="nav-link" target="_blank" rel="noopener">
                        <i class="nav-icon fas fa-clipboard-list"></i>
                        <p>
                            Log Viewer
                            <i class="right fas fa-external-link-alt"></i>
                        </p>
                    </a>
                </li>
                @endcan
                @endcanany

                <li class="nav-header">Bantuan</li>
                <li class="nav-item">
                    <a href="/panduan" class="nav-link {{ ($active ?? '') === 'panduan' ? 'active' : '' }}">
                        <i class="nav-icon far fa-question-circle"></i>
                        <p>Panduan Penggunaan</p>
                    </a>
                </li>
            </ul>
        </nav>
    </div>
</aside>
@endauth
