import { queryFromFilters } from '@/Support/dashboard';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

/**
 * Klik tanggal pada grafik daily pass rate untuk memfilter halaman ke tanggal
 * itu. Klik tanggal yang sama melepas filter dan kembali ke rentang sebelumnya.
 */
export function useDateDrilldown(props, routeName, routeParams = {}) {
    const previousRange = ref(null);

    const activeDate = computed(() =>
        props.filters.date_from === props.filters.date_to
            ? props.filters.date_from
            : null,
    );

    function rangeOverrides() {
        const previous = previousRange.value;

        return previous?.date_from && previous?.date_to
            ? { ...previous }
            : { date_from: null, date_to: null, range: null, period: null };
    }

    function filterByDate(date) {
        const isActive = activeDate.value === date;

        if (!isActive) {
            previousRange.value = {
                date_from: props.filters.date_from,
                date_to: props.filters.date_to,
                range: props.filters.range,
                period: props.filters.period,
            };
        }

        router.get(
            route(routeName, routeParams),
            queryFromFilters(
                props.filters,
                isActive
                    ? rangeOverrides()
                    : { date_from: date, date_to: date, range: null, period: 'daily' },
            ),
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    return { activeDate, filterByDate };
}
