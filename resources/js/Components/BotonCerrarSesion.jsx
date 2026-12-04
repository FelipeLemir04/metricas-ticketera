import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';

/**
 * Botón que cierra la sesión una sola vez.
 *
 * El primer clic invalida la sesión y renueva el token CSRF: un segundo clic saldría con el token
 * anterior y el servidor respondería 419. El ref bloquea los clics repetidos aunque lleguen antes
 * de que React vuelva a dibujar el botón deshabilitado.
 */
export default function BotonCerrarSesion({ className = '', title, children }) {
    const enviado = useRef(false);
    const [cerrando, setCerrando] = useState(false);

    const cerrarSesion = () => {
        if (enviado.current) return;
        enviado.current = true;
        setCerrando(true);

        router.post('/logout', {}, {
            onError: () => {
                enviado.current = false;
                setCerrando(false);
            },
        });
    };

    return (
        <button
            type="button"
            onClick={cerrarSesion}
            disabled={cerrando}
            aria-busy={cerrando}
            title={title}
            className={`${className} disabled:cursor-wait disabled:opacity-60`}
        >
            {children}
        </button>
    );
}
