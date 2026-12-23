@php
    $heading = $scope['is_global']
        ? 'Ringkasan Statistik per Wilayah (Semua Provinsi)'
        : 'Ringkasan Statistik per Wilayah (Yurisdiksi Anda)';

    $description = $scope['is_global']
        ? 'Agregasi laporan kerusakan per provinsi beserta pecahan kategori dan bulan pada periode ' . $scope['period_label'] . '.'
        : ($scope['allowed_provinces'] === []
            ? 'Akun Agency Anda belum memiliki penugasan provinsi yurisdiksi.'
            : 'Menampilkan statistik khusus provinsi yurisdiksi: ' . implode(', ', $scope['allowed_provinces']) . ' (' . $scope['period_label'] . ').');
@endphp

<x-filament-widgets::widget>
    {{-- The panel stylesheet has no Tailwind utilities, so the table is styled here. --}}
    <style>
        .waris-region-badges, .waris-region-table .flex { display: flex; flex-wrap: wrap; gap: 0.375rem; }
        .waris-region-badges { margin-bottom: 1rem; }
        .waris-region-table { overflow-x: auto; border: 1px solid #e5e7eb; border-radius: 0.75rem; }
        .waris-region-table table { width: 100%; min-width: 52rem; border-collapse: collapse; font-size: 0.875rem; }
        .waris-region-table th, .waris-region-table td { padding: 0.75rem 1rem; text-align: left; vertical-align: top; }
        .waris-region-table th { background: #f9fafb; white-space: nowrap; }
        .waris-region-table tbody tr { border-top: 1px solid #e5e7eb; }
        .waris-region-table .text-right { text-align: right; }
        .waris-region-table .justify-end { justify-content: flex-end; }
    </style>
    <x-filament::section
        :heading="$heading"
        :description="$description"
    >
        <x-slot name="afterHeader">
            <x-filament::input.wrapper inline-prefix>
                <x-filament::input.select
                    aria-label="Filter keberadaan laporan wilayah"
                    inline-prefix
                    wire:model.live="reportPresenceFilter"
                >
                    <option value="all">Semua Wilayah ({{ $allRegionsCount }})</option>
                    <option value="with_reports">Memiliki Laporan ({{ $summary['regions_with_reports'] }})</option>
                    <option value="without_reports">Tanpa Laporan ({{ $summary['regions_without_reports'] }})</option>
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </x-slot>

        @if ($allRegionsCount > 0)
            <div class="waris-region-badges">
                <x-filament::badge color="primary">
                    Total Wilayah: {{ $summary['total_regions'] }}
                </x-filament::badge>
                <x-filament::badge color="success">
                    Dengan Laporan: {{ $summary['regions_with_reports'] }}
                </x-filament::badge>
                <x-filament::badge color="gray">
                    Tanpa Laporan: {{ $summary['regions_without_reports'] }}
                </x-filament::badge>
                @if ($summary['unknown_province_reports'] > 0)
                    <x-filament::badge color="warning">
                        Wilayah Tidak Diketahui: {{ $summary['unknown_province_reports'] }} laporan (tidak dipetakan ke provinsi lain)
                    </x-filament::badge>
                @endif
            </div>
        @endif

        @if ($regions === [])
            <x-filament::empty-state
                :contained="false"
                heading="Tidak ada data statistik wilayah untuk ditampilkan"
                :description="$emptyMessage ?? 'Belum ada wilayah atau laporan yang sesuai dengan filter aktif.'"
                icon="heroicon-o-map"
                icon-color="gray"
            />
        @else
            @if ($summary['total_reports'] === 0 && filled($emptyMessage))
                <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                    {{ $emptyMessage }}
                </div>
            @endif

            <div class="waris-region-table">
                <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-700">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600 dark:bg-gray-800/60 dark:text-gray-300">
                        <tr>
                            <th class="px-4 py-3">Wilayah / Provinsi</th>
                            <th class="px-4 py-3 text-right">Total Laporan</th>
                            <th class="px-4 py-3 text-right">Terverifikasi</th>
                            <th class="px-4 py-3 text-right">Menunggu</th>
                            <th class="px-4 py-3">Pecahan Kategori</th>
                            <th class="px-4 py-3">Pecahan Bulanan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-900">
                        @foreach ($regions as $region)
                            <tr class="hover:bg-gray-50/70 dark:hover:bg-gray-800/40">
                                <td class="px-4 py-3 align-top">
                                    <div class="font-semibold text-gray-900 dark:text-white">
                                        {{ $region['province'] }}
                                    </div>
                                    <div class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $region['sites_count'] }} situs terdata
                                    </div>
                                    @if ($region['is_unknown'])
                                        <div class="mt-1">
                                            <x-filament::badge color="warning">
                                                Provinsi belum diketahui
                                            </x-filament::badge>
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-right align-top">
                                    <span class="font-bold text-gray-900 dark:text-white">
                                        {{ number_format($region['total_reports'], 0, ',', '.') }}
                                    </span>
                                    @if (! $region['has_reports'])
                                        <div class="mt-1 flex justify-end">
                                            <x-filament::badge color="gray">
                                                Belum ada laporan
                                            </x-filament::badge>
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-right align-top text-gray-700 dark:text-gray-300">
                                    {{ number_format($region['verified_reports'], 0, ',', '.') }}
                                </td>

                                <td class="px-4 py-3 text-right align-top text-gray-700 dark:text-gray-300">
                                    {{ number_format($region['pending_reports'], 0, ',', '.') }}
                                </td>

                                <td class="px-4 py-3 align-top">
                                    @if ($region['categories'] === [])
                                        <span class="text-xs text-gray-400">—</span>
                                    @else
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($region['categories'] as $category)
                                                <x-filament::badge color="success">
                                                    {{ $category['label'] }}: {{ $category['count'] }}
                                                </x-filament::badge>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3 align-top">
                                    @if ($region['months'] === [])
                                        <span class="text-xs text-gray-400">—</span>
                                    @else
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($region['months'] as $month)
                                                <x-filament::badge color="info">
                                                    {{ $month['label'] }}: {{ $month['count'] }}
                                                </x-filament::badge>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
