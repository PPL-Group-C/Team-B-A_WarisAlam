<x-filament-panels::page>
    {{-- Plain CSS: the admin panel does not load Tailwind utility classes. --}}
    <style>
        .waris-users-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 24px;
        }

        .waris-users-header h1 {
            margin: 6px 0;
            color: #111827;
            font-size: 24px;
            font-weight: 700;
            line-height: 1.25;
        }

        .waris-users-header p {
            color: #55645b;
            font-size: 15px;
        }

        .waris-users .fi-tabs {
            margin-bottom: 20px;
        }

        .waris-users .fi-ta-table thead th {
            background: var(--waris-light);
        }

        .waris-users {
            --waris-dark: #064e3b;
            --waris-light: #e7f5eb;
            --waris-pale: #f4faf5;
        }

        .waris-users .fi-ta-ctn {
            border: 1px solid #dce9df;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(6, 78, 59, .05);
        }

        .waris-users .fi-ta-header-cell {
            background: var(--waris-light);
            color: #315b48;
            font-size: 13px;
            font-weight: 600;
        }

        .waris-users .fi-ta-row:hover {
            background: var(--waris-pale);
        }

        .waris-users .fi-badge {
            border-radius: 999px;
            font-weight: 600;
        }

        .waris-users .fi-pagination {
            background: var(--waris-light);
            padding: 12px 18px;
        }

        .waris-users .fi-tabs {
            justify-content: flex-start;
            margin-left: 0;
        }

        .waris-users .fi-tabs-item {
            border-radius: 9px;
        }
    </style>

    <div class="waris-users">
        <div class="waris-users-header">
            <div>
                <h1>Pengguna</h1>

                <p>Tambah akun, atur peran, dan tentukan provinsi tugas petugas instansi.</p>
                @unless (auth()->user()?->hasRole('superadmin'))
                    <p >
                        Pengangkatan pengguna menjadi admin harus dilakukan oleh superadmin.
                    </p>
                @endunless
            </div>

            <a href="{{ \App\Filament\Resources\Users\UserResource::getUrl('create') }}"
               class="wa-btn">Tambah Pengguna Baru</a>
        </div>

        {{ $this->content }}
    </div>
</x-filament-panels::page>
