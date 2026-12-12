import { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useCallback, useMemo } from 'react';

export function useSigiPermisos() {
    const { auth, contexto, flash } = usePage<SharedData>().props;

    const setPermisos = useMemo(() => new Set(auth?.permisos ?? []), [auth?.permisos]);

    const can = useCallback((permiso: string): boolean => setPermisos.has(permiso), [setPermisos]);

    const canAny = useCallback((permisos: string[]): boolean => permisos.some((permiso) => setPermisos.has(permiso)), [setPermisos]);

    const puedeEditarAnio = useCallback(
        (esRegularizacionCerrado = false): boolean => {
            if (!contexto?.anio_cerrado) {
                return true;
            }

            return esRegularizacionCerrado && setPermisos.has('talleres.pagos.regularizar_cerrado');
        },
        [contexto?.anio_cerrado, setPermisos],
    );

    return {
        auth,
        contexto,
        flash,
        can,
        canAny,
        anioCerrado: Boolean(contexto?.anio_cerrado),
        puedeEditarAnio,
    };
}
