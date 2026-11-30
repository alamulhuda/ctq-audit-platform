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

/**
 * Klik batang periode (mis. minggu) untuk memfilter halaman ke rentang itu.
 * Klik periode yang sama melepas filter dan kembali ke rentang sebelumnya.
 */
export function useRangeDrilldown(props, routeName, routeParams = {}) {
    const previousRange = ref(null);

    const isActive = (start, end) =>
        props.filters.date_from === start && props.filters.date_to === end;

    function rangeOverrides() {
        const previous = previousRange.value;

        return previous?.date_from && previous?.date_to
            ? { ...previous }
            : { date_from: null, date_to: null, range: null, period: null };
    }

    function filterByRange(start, end, period = 'weekly') {
        const active = isActive(start, end);

        if (!active) {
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
                active
                    ? rangeOverrides()
                    : { date_from: start, date_to: end, range: null, period },
            ),
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }

    return { filterByRange };
}
