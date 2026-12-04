import PaginaSimpleLayout from '@/Layouts/PaginaSimpleLayout';
import { Head, Link } from '@inertiajs/react';

const ESTILO_ACCION = {
    usuario_creado: 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-400 dark:ring-green-500/20',
    usuario_actualizado: 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/20',
    password_restablecida: 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/20',
    usuario_eliminado: 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/20',
    equipo_renombrado: 'bg-slate-50 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-500/20',
};

const NOMBRE_CAMPO = {
    name: 'Nombre',
    email: 'Correo',
    rol: 'Rol',
    activo: 'Activo',
    equipos: 'Equipos (ids)',
    nombre: 'Nombre',
};

const mostrarValor = (valor) => {
    if (valor === null || valor === undefined || valor === '') return '—';
    if (typeof valor === 'boolean') return valor ? 'Sí' : 'No';
    if (Array.isArray(valor)) return valor.length > 0 ? valor.join(', ') : 'Ninguno';
    return String(valor);
};

function Cambios({ cambios }) {
    if (!cambios) return null;

    return (
        <ul className="mt-1.5 space-y-0.5 text-xs text-slate-500 dark:text-slate-400">
            {Object.entries(cambios).map(([campo, { antes, despues }]) => (
                <li key={campo}>
                    <span className="font-medium text-slate-600 dark:text-slate-300">{NOMBRE_CAMPO[campo] ?? campo}:</span>{' '}
                    {mostrarValor(antes)} → {mostrarValor(despues)}
                </li>
            ))}
        </ul>
    );
}

const claseBotonPagina = 'rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-1.5 text-sm font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors';

export default function Auditoria({ registros }) {
    return (
        <PaginaSimpleLayout ancho="max-w-6xl">
            <Head title="Auditoría" />

            <div>
                <p className="text-xs font-semibold uppercase tracking-wider text-blue-600 dark:text-sky-400">Administración</p>
                <h1 className="mt-0.5 text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Auditoría</h1>
                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    Registro de las acciones de administración sobre usuarios y equipos: quién las hizo, cuándo y qué cambió.
                </p>
            </div>

            <section className="overflow-hidden rounded-2xl border border-slate-200/70 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm">
                <div className="overflow-x-auto">
                    <table className="min-w-full text-sm">
                        <thead className="bg-slate-50 dark:bg-slate-800/60">
                            <tr>
                                {['Fecha', 'Autor', 'Acción', 'Detalle'].map(columna => (
                                    <th key={columna} className="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 whitespace-nowrap">{columna}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {registros.data.map(registro => (
                                <tr key={registro.id} className="align-top">
                                    <td className="px-5 py-3.5 whitespace-nowrap tabular-nums text-slate-500 dark:text-slate-400">{registro.fecha}</td>
                                    <td className="px-5 py-3.5 whitespace-nowrap text-slate-700 dark:text-slate-200">{registro.autor}</td>
                                    <td className="px-5 py-3.5 whitespace-nowrap">
                                        <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset ${ESTILO_ACCION[registro.accion] ?? ESTILO_ACCION.equipo_renombrado}`}>
                                            {registro.accionEtiqueta}
                                        </span>
                                    </td>
                                    <td className="px-5 py-3.5 text-slate-700 dark:text-slate-200">
                                        {registro.descripcion}
                                        <Cambios cambios={registro.cambios} />
                                    </td>
                                </tr>
                            ))}
                            {registros.data.length === 0 && (
                                <tr>
                                    <td colSpan="4" className="px-5 py-12 text-center text-sm text-slate-500 dark:text-slate-400">Todavía no hay acciones registradas.</td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>

                {registros.last_page > 1 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 dark:border-slate-800 px-5 py-3">
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            {registros.from}–{registros.to} de {registros.total}
                        </p>
                        <div className="flex items-center gap-2">
                            {registros.prev_page_url && <Link href={registros.prev_page_url} preserveScroll className={claseBotonPagina}>Más recientes</Link>}
                            {registros.next_page_url && <Link href={registros.next_page_url} preserveScroll className={claseBotonPagina}>Más antiguas</Link>}
                        </div>
                    </div>
                )}
            </section>
        </PaginaSimpleLayout>
    );
}
