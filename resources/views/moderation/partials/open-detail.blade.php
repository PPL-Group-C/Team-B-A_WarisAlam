{{-- On phones the detail sits below the list, so a chosen report scrolls into view. --}}
@push('scripts')
<script>
    if (matchMedia('(max-width: 1023px)').matches && new URLSearchParams(location.search).has('report')) {
        addEventListener('load', () => document.getElementById('detail')?.scrollIntoView());
    }
</script>
@endpush
