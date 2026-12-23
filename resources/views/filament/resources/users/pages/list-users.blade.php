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

        .waris-users-header small {
            color: #065f46;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .1em;
        }

        .waris-users-header h1 {
            margin: 6px 0;
            color: #111827;
            font-size: 24px;
            font-weight: 700;
            line-height: 1.25;
        }

        .waris-users-header p {
            color: #6b7280;
            font-size: 14px;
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
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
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

        .waris-users .waris-add-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--waris-dark);
            color: white;
            padding: 11px 18px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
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
                <small>WARIS ALAM / ADMINISTRASI</small>

                <h1>Tata Kelola Akun & Penugasan Yurisdiksi</h1>

                <p>
                    Manajemen hak akses, penugasan wilayah Balai Pelestarian Kebudayaan (BPK) & Balai KSDA.
                </p>
                @unless (auth()->user()?->hasRole('superadmin'))
                    <p class="mt-2 text-sm font-medium text-amber-700">
                        Pengangkatan pengguna menjadi admin harus dilakukan oleh superadmin.
                    </p>
                @endunless
            </div>

            <a href="{{ \App\Filament\Resources\Users\UserResource::getUrl('create') }}"
               class="waris-add-button">+ Tambah Pengguna Baru</a>
        </div>

        {{ $this->content }}
    </div>
</x-filament-panels::page>
