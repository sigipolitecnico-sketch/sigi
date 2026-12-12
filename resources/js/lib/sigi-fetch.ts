declare global {
    interface Window {
        __SIGI_CSRF_TOKEN__?: string;
    }
}

/**
 * Mantiene sincronizado el <meta name="csrf-token"> y la referencia en memoria
 * cada vez que Inertia carga o navega (ej. tras cerrar e iniciar sesión sin recargar <head>).
 */
export function sincronizarMetaCsrf(token?: string | null): void {
    if (typeof window === 'undefined' || !token) {
        return;
    }

    window.__SIGI_CSRF_TOKEN__ = token;

    const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
    if (meta) {
        meta.content = token;
    }
}

function leerCookieXsrf(): string {
    if (typeof document === 'undefined') {
        return '';
    }

    const coincidencia = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (!coincidencia) {
        return '';
    }

    try {
        return decodeURIComponent(coincidencia[1]);
    } catch {
        return '';
    }
}

/**
 * Convierte URLs locales generadas por Ziggy a rutas relativas del mismo origen actual
 * para garantizar el envío de la cookie de sesión tanto en localhost como en 127.0.0.1.
 */
export function normalizarRutaLocal(url: string): string {
    if (typeof window === 'undefined' || url.startsWith('/')) {
        return url;
    }

    try {
        const destino = new URL(url, window.location.origin);
        const esLoopbackDestino = destino.hostname === 'localhost' || destino.hostname === '127.0.0.1';
        const esLoopbackActual = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';

        if (destino.origin === window.location.origin || (esLoopbackDestino && esLoopbackActual && destino.port === window.location.port)) {
            return `${destino.pathname}${destino.search}${destino.hash}`;
        }
    } catch {
        return url;
    }

    return url;
}

/**
 * Construye las cabeceras CSRF vigentes priorizando la cookie XSRF-TOKEN renovada por Laravel
 * en cada respuesta (igual que Inertia/Axios) y respaldando con el token compartido sincronizado.
 */
export function obtenerCabecerasCsrf(): Record<string, string> {
    const xsrfCookie = leerCookieXsrf();
    if (xsrfCookie !== '') {
        return { 'X-XSRF-TOKEN': xsrfCookie };
    }

    const tokenSincronizado =
        (typeof window !== 'undefined' ? window.__SIGI_CSRF_TOKEN__ : undefined) ??
        (typeof document !== 'undefined' ? document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content : undefined) ??
        '';

    return tokenSincronizado !== '' ? { 'X-CSRF-TOKEN': tokenSincronizado } : {};
}

/**
 * Wrapper estándar de fetch para llamadas JSON/FormData internas de SIGI con sesión y CSRF activos.
 */
export function sigiFetch(url: string, init: RequestInit = {}): Promise<Response> {
    const metodo = (init.method ?? 'GET').toUpperCase();
    const requiereCsrf = metodo !== 'GET' && metodo !== 'HEAD' && metodo !== 'OPTIONS';

    const cabeceras = new Headers(init.headers ?? {});
    if (!cabeceras.has('Accept')) {
        cabeceras.set('Accept', 'application/json');
    }
    if (!cabeceras.has('X-Requested-With')) {
        cabeceras.set('X-Requested-With', 'XMLHttpRequest');
    }

    if (requiereCsrf) {
        const csrfHeaders = obtenerCabecerasCsrf();
        for (const [clave, valor] of Object.entries(csrfHeaders)) {
            if (!cabeceras.has(clave)) {
                cabeceras.set(clave, valor);
            }
        }
    }

    return fetch(normalizarRutaLocal(url), {
        ...init,
        credentials: init.credentials ?? 'same-origin',
        headers: cabeceras,
    });
}
