/**
 * Helper `route(name, params)` pengganti Ziggy untuk frontend Vue 3 + Inertia.
 * Mendukung:
 *   - route('dashboard')
 *   - route('rqc.input.create', model.id)
 *   - route('dashboard.ctq', { ctqType: 1, model_id: 2 })
 *   - route().current('dashboard') / route().current('rqc.input.*')
 */

export const ROUTES = {
    // Auth
    login: '/login',
    logout: '/logout',
    'password.request': '/forgot-password',
    'password.email': '/forgot-password',
    'password.reset': '/reset-password/:token',
    'password.store': '/reset-password',
    'password.confirm': '/confirm-password',
    'password.update': '/password',
    'verification.notice': '/verify-email',
    'verification.verify': '/verify-email/:id/:hash',
    'verification.send': '/email/verification-notification',

    // Profile
    'profile.edit': '/profile',
    'profile.update': '/profile',
    'profile.destroy': '/profile',

    // Dashboard auditor
    home: '/',
    dashboard: '/dashboard',
    'dashboard.ctq': '/dashboard/ctq/:ctqType',
    'dashboard.rqc': '/dashboard/rqc',
    'dashboard.defect-ctq': '/dashboard/defect-ctq',
    'dashboard.rqc.immediate-action': '/dashboard/rqc/immediate-action',
    'dashboard.tqc': '/dashboard/tqc',

    // Portal dokumen CTQ & QR publik
    'ctq-documents.index': '/ctq-documents',
    'ctq-documents.show': '/ctq-documents/:ctqDocument',
    'public.ctq-documents.file': '/d/f/:token',
    'public.ctq-documents.label': '/d/l/:token',
    'public.ctq-documents.label-zip': '/d/l/:token/zip',
    'public.ctq-documents.show': '/d/m/:token',
    'public.ctq-documents.zip': '/d/m/:token/zip',

    // RQC mobile roving
    'rqc.index': '/rqc',
    'rqc.profile': '/rqc/profil',
    'rqc.history': '/rqc/riwayat',
    'rqc.history.show': '/rqc/riwayat/:inspection',
    'rqc.history.edit': '/rqc/riwayat/:inspection/edit',
    'rqc.history.update': '/rqc/riwayat/:inspection',
    'rqc.input.check-session': '/rqc/input/cek-sesi',
    'rqc.input.setup': '/rqc/input/:model/setup',
    'rqc.input.store': '/rqc/input/:model',
    'rqc.input.create': '/rqc/input/:model',

    // Admin
    'admin.login': '/admin/login',
    'admin.dashboard': '/admin',
    'filament.admin.pages.dashboard': '/admin',

    'admin.notifications.index': '/admin/notifications',
    'admin.notifications.read-all': '/admin/notifications/read-all',
    'admin.notifications.read': '/admin/notifications/:notificationId/read',

    'admin.rqc-inspections.index': '/admin/rqc-inspections',
    'admin.rqc-inspections.export-xlsx': '/admin/rqc-inspections/export-xlsx',
    'admin.rqc-inspections.create': '/admin/rqc-inspections/create',
    'admin.rqc-inspections.model-setup': '/admin/rqc-inspections/model-setup/:model',
    'admin.rqc-inspections.store': '/admin/rqc-inspections',
    'admin.rqc-inspections.bulk-destroy': '/admin/rqc-inspections/bulk-destroy',
    'admin.rqc-inspections.show': '/admin/rqc-inspections/:rqcInspection',
    'admin.rqc-inspections.edit': '/admin/rqc-inspections/:rqcInspection/edit',
    'admin.rqc-inspections.update': '/admin/rqc-inspections/:rqcInspection',
    'admin.rqc-inspections.destroy': '/admin/rqc-inspections/:rqcInspection',

    'admin.rqc-import.index': '/admin/rqc-import',
    'admin.rqc-import.template': '/admin/rqc-import/template',
    'admin.rqc-import.preview': '/admin/rqc-import/preview',
    'admin.rqc-import.import': '/admin/rqc-import/import',

    'admin.tqc-import.upload': '/admin/tqc-import',
    'admin.tqc-import.template': '/admin/tqc-import/template',
    'admin.tqc-import.preview': '/admin/tqc-import/preview',
    'admin.tqc-import.store': '/admin/tqc-import/import',

    'admin.tqc-imports.index': '/admin/tqc-imports',
    'admin.tqc-imports.show': '/admin/tqc-imports/:tqcImport',
    'admin.tqc-imports.destroy': '/admin/tqc-imports/:tqcImport',

    'admin.tqc-inspections.index': '/admin/tqc-inspections',
    'admin.tqc-inspections.store': '/admin/tqc-inspections',
    'admin.tqc-defects.update': '/admin/tqc-defects/:tqcDefect',
    'admin.tqc-inspections.header': '/admin/tqc-inspections/:tqcInspection/header',
    'admin.tqc-defects.destroy': '/admin/tqc-defects/:tqcDefect',

    'admin.tqc-daily-checks.index': '/admin/tqc-daily-checks',
    'admin.tqc-daily-checks.sync': '/admin/tqc-daily-checks/sync',
    'admin.tqc-daily-checks.show': '/admin/tqc-daily-checks/:tqcDailyCheck',
    'admin.tqc-daily-checks.update': '/admin/tqc-daily-checks/:tqcDailyCheck',
    'admin.tqc-daily-checks.destroy': '/admin/tqc-daily-checks/:tqcDailyCheck',

    'admin.models.index': '/admin/models',
    'admin.models.store': '/admin/models',
    'admin.models.bulk-status': '/admin/models/bulk-status',
    'admin.models.edit': '/admin/models/:model',
    'admin.models.update': '/admin/models/:model',
    'admin.models.destroy': '/admin/models/:model',
    'admin.models.duplicate': '/admin/models/:model/duplicate',
    'admin.models.toggle-area': '/admin/models/:model/toggle-area',
    'admin.models.sync-cells': '/admin/models/:model/sync-cells',

    'admin.model-processes.index': '/admin/model-processes',
    'admin.model-processes.store': '/admin/model-processes',
    'admin.model-processes.bulk-status': '/admin/model-processes/bulk-status',
    'admin.model-processes.update': '/admin/model-processes/:modelProcess',
    'admin.model-processes.destroy': '/admin/model-processes/:modelProcess',
    'admin.model-processes.defects.store': '/admin/model-processes/:modelProcess/defects',
    'admin.process-defects.update': '/admin/process-defects/:processDefect',
    'admin.process-defects.destroy': '/admin/process-defects/:processDefect',

    'admin.usp-groups.index': '/admin/usp-groups',
    'admin.usp-groups.store': '/admin/usp-groups',
    'admin.usp-groups.update': '/admin/usp-groups/:uspGroup',
    'admin.usp-groups.destroy': '/admin/usp-groups/:uspGroup',

    'admin.areas.index': '/admin/areas',
    'admin.areas.store': '/admin/areas',
    'admin.areas.update': '/admin/areas/:area',
    'admin.areas.destroy': '/admin/areas/:area',

    'admin.cells.index': '/admin/cells',
    'admin.cells.store': '/admin/cells',
    'admin.cells.update': '/admin/cells/:cell',
    'admin.cells.destroy': '/admin/cells/:cell',

    'admin.ctq-types.index': '/admin/ctq-types',
    'admin.ctq-types.store': '/admin/ctq-types',
    'admin.ctq-types.update': '/admin/ctq-types/:ctqType',
    'admin.ctq-types.destroy': '/admin/ctq-types/:ctqType',

    'admin.articles.index': '/admin/articles',
    'admin.articles.store': '/admin/articles',
    'admin.articles.update': '/admin/articles/:article',
    'admin.articles.destroy': '/admin/articles/:article',

    'admin.purchase-orders.index': '/admin/purchase-orders',
    'admin.purchase-orders.store': '/admin/purchase-orders',
    'admin.purchase-orders.update': '/admin/purchase-orders/:purchaseOrder',
    'admin.purchase-orders.destroy': '/admin/purchase-orders/:purchaseOrder',

    'admin.users.index': '/admin/users',
    'admin.users.store': '/admin/users',
    'admin.users.update': '/admin/users/:user',
    'admin.users.destroy': '/admin/users/:user',
    'admin.roles.index': '/admin/roles',

    'admin.settings.index': '/admin/settings',
    'admin.settings.store': '/admin/settings',
    'admin.settings.update': '/admin/settings/:setting',

    'admin.dashboard-settings.edit': '/admin/dashboard-settings',
    'admin.dashboard-settings.update': '/admin/dashboard-settings',
    'admin.dashboard-settings.reset': '/admin/dashboard-settings/reset',

    'admin.ctq-documents.index': '/admin/ctq-documents',
    'admin.ctq-documents.store': '/admin/ctq-documents',
    'admin.ctq-documents.edit': '/admin/ctq-documents/:ctqDocument/edit',
    'admin.ctq-documents.update': '/admin/ctq-documents/:ctqDocument',
    'admin.ctq-documents.destroy': '/admin/ctq-documents/:ctqDocument',
    'admin.ctq-documents.regenerate-token': '/admin/ctq-documents/:ctqDocument/regenerate-token',
    'admin.ctq-documents.points.store': '/admin/ctq-documents/:ctqDocument/points',
    'admin.ctq-document-points.update': '/admin/ctq-document-points/:point',
    'admin.ctq-document-points.destroy': '/admin/ctq-document-points/:point',
    'admin.ctq-document-points.attachments.store': '/admin/ctq-document-points/:point/attachments',
    'admin.ctq-document-points.labels.update': '/admin/ctq-document-points/:point/labels',
    'admin.ctq-document-attachments.update': '/admin/ctq-document-attachments/:attachment',
    'admin.ctq-document-attachments.destroy': '/admin/ctq-document-attachments/:attachment',
};

function patternToRegex(template) {
    const escaped = template
        .replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
        .replace(/:([A-Za-z0-9_]+)/g, '[^/]+');
    return new RegExp(`^${escaped}/?$`);
}

function matchRouteName(pathname) {
    const cleanPath = pathname === '/' ? '/' : pathname.replace(/\/+$/, '');
    // Cek exact static routes dulu, baru route berparameter
    const entries = Object.entries(ROUTES);
    for (const [name, template] of entries) {
        if (!template.includes(':') && template === cleanPath) {
            return name;
        }
    }
    for (const [name, template] of entries) {
        if (template.includes(':') && patternToRegex(template).test(cleanPath)) {
            return name;
        }
    }
    return null;
}

function wildcardToRegex(pattern) {
    const escaped = pattern
        .replace(/[.+?^${}()|[\]\\]/g, '\\$&')
        .replace(/\*/g, '.*');
    return new RegExp(`^${escaped}$`);
}

function buildUrl(name, params) {
    const template = ROUTES[name];
    if (!template) {
        console.warn(`[route] Unknown route name: "${name}"`);
        return '#';
    }

    const paramKeys = [...template.matchAll(/:([A-Za-z0-9_]+)/g)].map((m) => m[1]);
    let url = template;
    const query = {};

    if (params !== undefined && params !== null) {
        if (typeof params === 'object' && !Array.isArray(params)) {
            const consumed = new Set();
            for (const key of paramKeys) {
                if (params[key] !== undefined && params[key] !== null) {
                    url = url.replace(`:${key}`, encodeURIComponent(String(params[key])));
                    consumed.add(key);
                }
            }
            for (const [k, v] of Object.entries(params)) {
                if (consumed.has(k)) continue;
                if (v === undefined || v === null || v === '') continue;
                query[k] = v;
            }
        } else if (Array.isArray(params)) {
            paramKeys.forEach((key, idx) => {
                if (params[idx] !== undefined && params[idx] !== null) {
                    url = url.replace(`:${key}`, encodeURIComponent(String(params[idx])));
                }
            });
        } else if (paramKeys.length > 0) {
            url = url.replace(`:${paramKeys[0]}`, encodeURIComponent(String(params)));
        }
    }

    const searchParams = new URLSearchParams();
    for (const [k, v] of Object.entries(query)) {
        if (Array.isArray(v)) {
            v.forEach((item) => {
                if (item !== undefined && item !== null && item !== '') {
                    searchParams.append(`${k}[]`, String(item));
                }
            });
        } else {
            searchParams.set(k, String(v));
        }
    }

    const qs = searchParams.toString();
    return qs ? `${url}?${qs}` : url;
}

export function route(name, params) {
    if (!name) {
        return {
            current(pattern) {
                const currentName =
                    typeof window !== 'undefined'
                        ? matchRouteName(window.location.pathname)
                        : null;
                if (!pattern) {
                    return currentName;
                }
                if (!currentName) {
                    return false;
                }
                if (pattern.includes('*')) {
                    return wildcardToRegex(pattern).test(currentName);
                }
                return currentName === pattern;
            },
            has(routeName) {
                return Object.prototype.hasOwnProperty.call(ROUTES, routeName);
            },
        };
    }

    return buildUrl(name, params);
}

export const RoutePlugin = {
    install(app) {
        app.config.globalProperties.route = route;
        if (typeof window !== 'undefined') {
            window.route = route;
        }
    },
};
