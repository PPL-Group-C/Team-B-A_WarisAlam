<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Filter antrean yang dikirim ulang lewat input tersembunyi "return_query",
 * supaya setelah sebuah aksi dasbor kembali ke filter yang sama.
 */
trait KeepsQueueFilters
{
    /**
     * @param  list<string>  $keys  parameter filter yang boleh dipertahankan
     * @return array<string, string>
     */
    protected function returnFilters(Request $request, array $keys): array
    {
        parse_str((string) $request->input('return_query', ''), $query);

        return array_filter(
            array_intersect_key($query, array_flip($keys)),
            fn ($value) => is_string($value) && $value !== '',
        );
    }
}
