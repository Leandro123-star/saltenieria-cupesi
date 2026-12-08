/*
 * Ventas sin conexión – Salteñería Cupesí
 *
 * Cola de ventas en IndexedDB (base "cupesi", almacén "cola_ventas") y
 * sincronizador con el servidor (POST /ventas/sincronizar).
 *
 * Cada venta guardada sin internet lleva un UUID creado en el navegador; el
 * servidor no registra dos veces el mismo UUID. Estados en la cola:
 *   PENDIENTE  – esperando ser enviada.
 *   RECHAZADA  – el servidor no la aceptó; queda visible con el mensaje para
 *                reintentar o descartar.
 * Las ventas SINCRONIZADAS u OBSERVADAS se borran de la cola (ya están en la nube).
 *
 * Requiere window.CUPESI = { idUsuario, nombreUsuario, idSucursal, rutas: { token, sincronizar, ventas } }.
 */
(function () {
    'use strict';

    const CFG = window.CUPESI || {};
    const DB_NOMBRE = 'cupesi';
    const ALMACEN = 'cola_ventas';
    const LOTE = 50;
    let sincronizando = false;
    let sesionVencida = false;
    let ultimoAviso = null;

    function abrirBD() {
        return new Promise((ok, error) => {
            const req = indexedDB.open(DB_NOMBRE, 1);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains(ALMACEN)) {
                    db.createObjectStore(ALMACEN, { keyPath: 'uuid' });
                }
            };
            req.onsuccess = () => ok(req.result);
            req.onerror = () => error(req.error);
        });
    }

    async function operar(modo, accion) {
        const db = await abrirBD();
        return new Promise((ok, error) => {
            const tx = db.transaction(ALMACEN, modo);
            const resultado = accion(tx.objectStore(ALMACEN));
            tx.oncomplete = () => { db.close(); ok(resultado && 'result' in resultado ? resultado.result : undefined); };
            tx.onerror = () => { db.close(); error(tx.error); };
            tx.onabort = () => { db.close(); error(tx.error); };
        });
    }

    const todas = () => operar('readonly', s => s.getAll()).then(v => (v || []).sort((a, b) => a.fecha_venta_local.localeCompare(b.fecha_venta_local)));
    const guardarRegistro = venta => operar('readwrite', s => s.put(venta));
    const borrar = uuid => operar('readwrite', s => s.delete(uuid));

    function avisarCambio() {
        document.dispatchEvent(new CustomEvent('cupesi:cola'));
        actualizarIndicador();
    }

    /** Guarda en la cola una venta hecha sin conexión. */
    async function guardarVenta(venta) {
        await guardarRegistro(Object.assign({ estado: 'PENDIENTE', mensaje: null }, venta));
        avisarCambio();
    }

    /** Ventas de la cola, opcionalmente de una sola sucursal. */
    async function listar(idSucursal) {
        const lista = await todas();
        return idSucursal ? lista.filter(v => Number(v.id_sucursal) === Number(idSucursal)) : lista;
    }

    /** Unidades por producto aún no sincronizadas en la sucursal (para el stock local). */
    async function unidadesPendientes(idSucursal) {
        const mapa = {};
        for (const v of await listar(idSucursal)) {
            for (const d of v.detalles) mapa[d.id_producto] = (mapa[d.id_producto] || 0) + Number(d.cantidad);
        }
        return mapa;
    }

    async function descartar(uuid) {
        await borrar(uuid);
        avisarCambio();
    }

    async function reintentar(uuid) {
        const lista = await todas();
        const venta = lista.find(v => v.uuid === uuid);
        if (!venta) return;
        venta.estado = 'PENDIENTE';
        venta.mensaje = null;
        await guardarRegistro(venta);
        avisarCambio();
        return sincronizar();
    }

    async function pedirToken() {
        const r = await fetch(CFG.rutas.token, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        if (r.status === 401 || r.status === 419 || r.redirected || !r.ok) return null;
        const datos = await r.json();
        return Number(datos.id_usuario) === Number(CFG.idUsuario) ? datos.token : null;
    }

    /** Envía al servidor las ventas PENDIENTES del usuario con sesión abierta. */
    async function sincronizar() {
        if (sincronizando || !CFG.rutas || !navigator.onLine) { actualizarIndicador(); return; }
        sincronizando = true;
        try {
            const propias = (await todas()).filter(v => v.estado === 'PENDIENTE' && Number(v.id_usuario) === Number(CFG.idUsuario));
            if (!propias.length) return;

            const token = await pedirToken();
            if (!token) { sesionVencida = true; return; }
            sesionVencida = false;

            let observadas = 0;
            for (let i = 0; i < propias.length; i += LOTE) {
                const lote = propias.slice(i, i + LOTE);
                const r = await fetch(CFG.rutas.sincronizar, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ ventas: lote }),
                });
                if (r.status === 401 || r.status === 419) { sesionVencida = true; return; }
                if (!r.ok) return; // se reintenta más tarde
                const { resultados } = await r.json();
                for (const res of resultados) {
                    if (res.estado === 'SINCRONIZADA' || res.estado === 'OBSERVADA') {
                        if (res.estado === 'OBSERVADA') observadas++;
                        await borrar(res.uuid);
                    } else {
                        const venta = lote.find(v => v.uuid === res.uuid);
                        if (venta) await guardarRegistro(Object.assign(venta, { estado: 'RECHAZADA', mensaje: res.mensaje || 'No se pudo registrar.' }));
                    }
                }
            }
            if (observadas) ultimoAviso = observadas + (observadas === 1 ? ' venta sincronizada quedó observada' : ' ventas sincronizadas quedaron observadas') + ' para revisión del administrador.';
        } catch (e) {
            // Falla de red: la cola queda intacta y se reintenta luego.
        } finally {
            sincronizando = false;
            avisarCambio();
        }
    }

    async function actualizarIndicador() {
        const chip = document.getElementById('estado-conexion');
        if (!chip) return;
        let lista = [];
        try { lista = await todas(); } catch (e) { /* IndexedDB no disponible */ }
        const propias = lista.filter(v => Number(v.id_usuario) === Number(CFG.idUsuario));
        const pendientes = propias.filter(v => v.estado === 'PENDIENTE').length;
        const rechazadas = propias.filter(v => v.estado === 'RECHAZADA').length;
        const ajenas = lista.length - propias.length;
        const partes = [];
        let tipo = 'ok';

        if (!navigator.onLine) { partes.push('● Sin conexión'); tipo = 'off'; } else { partes.push('● En línea'); }
        if (pendientes) partes.push(pendientes + (pendientes === 1 ? ' venta pendiente' : ' ventas pendientes'));
        if (sesionVencida && pendientes) { partes.push('inicia sesión para sincronizar'); tipo = 'warn'; }
        if (rechazadas) { partes.push(rechazadas + ' con error'); tipo = 'warn'; }
        if (ajenas) partes.push(ajenas + ' de otro usuario');

        chip.textContent = partes.join(' · ');
        chip.dataset.estado = tipo;
        chip.title = ultimoAviso || (pendientes || rechazadas ? 'Ver ventas pendientes de sincronizar' : 'Estado de la conexión');
        chip.href = CFG.rutas ? CFG.rutas.ventas + '#pendientes' : '#';
        if (ultimoAviso) {
            const aviso = document.getElementById('aviso-sincronizacion');
            if (aviso) { aviso.textContent = ultimoAviso; aviso.style.display = ''; }
            ultimoAviso = null;
        }
    }

    window.CupesiOffline = { guardarVenta, listar, unidadesPendientes, descartar, reintentar, sincronizar, actualizarIndicador };

    window.addEventListener('online', sincronizar);
    window.addEventListener('offline', actualizarIndicador);
    setInterval(sincronizar, 60000);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sincronizar);
    else sincronizar();
})();
