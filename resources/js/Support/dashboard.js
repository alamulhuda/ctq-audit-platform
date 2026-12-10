export function formatPercent(value, digits = 1) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '—';
    }

    return `${(Number(value) * 100).toFixed(digits)}%`;
}

export function formatNumber(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    return new Intl.NumberFormat('id-ID').format(Number(value));
}

/**
 * Potong nama panjang (proses/defect) supaya label chart tetap proporsional
 * dan tidak keluar kartu, mis. "Over cementing/over primer @1.0 - 2.0 mm".
 */
export function truncateLabel(value, max = 18) {
    const text = String(value ?? '').trim();

    if (text.length <= max) {
        return text;
    }

    return `${text.slice(0, max - 1).trimEnd()}…`;
}

export function checkingTimeLabel(value) {
    return value === 'AFTERNOON' ? 'Afternoon' : value === 'MORNING' ? 'Morning' : value;
}

export function periodLabel(period) {
    return (
        {
            daily: 'Harian',
            weekly: 'Mingguan',
            monthly: 'Bulanan',
        }[period] ?? period
    );
}

/**
 * Query string filter bersama. Nilai kosong tidak dikirim supaya URL bersih.
 */
export function queryFromFilters(filters, overrides = {}) {
    const query = {
        date_from: filters.date_from,
        date_to: filters.date_to,
        period: filters.period,
        model_id: filters.model_id,
        cell_id: filters.cell_id,
        purchase_order_id: filters.purchase_order_id,
        process_id: filters.process_id,
        defect_id: filters.defect_id,
        area_id: filters.area_id,
        checking_time: filters.checking_time,
        ctq_type_id: filters.ctq_type_id,
        usp_group: filters.usp_group,
        range: filters.range,
        ...overrides,
    };

    Object.keys(query).forEach((key) => {
        const value = query[key];
        // 'all' berarti tanpa filter untuk pilihan seperti model/cell,
        // tetapi `range=all` justru filter aktif "Semua tanggal".
        const isAllPlaceholder = value === 'all' && key !== 'range';

        if (value === null || value === undefined || value === '' || isAllPlaceholder) {
            delete query[key];
        }
    });

    // Rentang "semua tanggal" ditentukan server (tanggal data paling awal),
    // jadi tanggal eksplisit tidak perlu ikut supaya labelnya tetap konsisten.
    if (query.range === 'all') {
        delete query.date_from;
        delete query.date_to;
    }

    return query;
}

export function todayString() {
    const now = new Date();
    const month = `${now.getMonth() + 1}`.padStart(2, '0');
    const day = `${now.getDate()}`.padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

export function shiftDate(dateString, days) {
    const date = new Date(`${dateString}T00:00:00`);

    date.setDate(date.getDate() + days);

    return `${date.getFullYear()}-${`${date.getMonth() + 1}`.padStart(2, '0')}-${`${date.getDate()}`.padStart(2, '0')}`;
}

export function firstDayOfMonth(dateString) {
    const date = new Date(`${dateString}T00:00:00`);

    return `${date.getFullYear()}-${`${date.getMonth() + 1}`.padStart(2, '0')}-01`;
}


const MONTHS_ID = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
];

export function formatDateShort(value) {
    if (!value) {
        return '—';
    }

    const [year, month, day] = String(value).slice(0, 10).split('-');

    return `${day} ${MONTHS_ID[Number(month) - 1] ?? month} ${year}`;
}

export function formatDateRange(from, to) {
    if (!from || !to) {
        return 'Pilih rentang tanggal';
    }

    return from === to
        ? formatDateShort(from)
        : `${formatDateShort(from)} – ${formatDateShort(to)}`;
}

export function shiftDays(value, days) {
    return shiftDate(value, days);
}

/**
 * Jumlah hari inklusif antara dua tanggal (YYYY-MM-DD).
 */
export function countDays(from, to) {
    if (!from || !to) {
        return 0;
    }

    const start = new Date(`${from}T00:00:00`);
    const end = new Date(`${to}T00:00:00`);

    return Math.round((end - start) / 86400000) + 1;
}
