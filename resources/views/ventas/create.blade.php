@extends('layouts.app')
@section('title','Registrar venta')
@section('content')
<div class="heading">
    <div class="actions">
        <a class="btn out" href="{{ route('ventas.index') }}">← Volver</a>
        <h2 style="margin:0">Registrar venta</h2>
    </div>
    <span class="pill {{ $cajaAbierta ? '' : 'off' }}">{{ $cajaAbierta ? 'Caja abierta' : 'Caja cerrada' }}</span>
</div>
@if(!$cajaAbierta)<div class="notice">Debes disponer de una caja abierta para registrar ventas. Solicita al usuario autorizado que la abra desde el módulo Caja.</div>@endif
<div class="split"><div class="card"><h2>Selecciona los productos</h2><div class="formgrid"><div class="f"><label>Buscar</label><input id="search" oninput="renderProducts()" placeholder="Nombre del producto"></div><div class="f"><label>Categoría</label><select id="category" onchange="renderProducts()"><option value="">Todas</option>@foreach($categorias as $cat)<option value="{{ $cat->id_categoria }}">{{ $cat->nombre }}</option>@endforeach</select></div></div><div class="product-grid" id="products"></div></div><div class="card"><h2>Carrito</h2><div id="cart"><p class="muted">Agrega productos al carrito.</p></div><div class="tot"><span>Total</span><span>Bs <b id="total">0.00</b></span></div><h2>Pagos</h2><div id="payments"></div><button type="button" class="btn out small" onclick="addPayment()">+ Añadir método</button><p id="error" class="error" style="display:none"></p><div id="recibo-offline" class="notice" role="status" style="display:none;margin-top:10px"></div><button type="button" id="btn-confirmar" class="btn" style="width:100%;margin-top:12px" onclick="saveSale()" @disabled(!$cajaAbierta)>✓ Confirmar venta</button></div></div>
<script>
const products=@json($productosData, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP);const methods=@json($metodosData, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP);let cart=[],payments=[{methodId:methods[0]?.id||'',amount:0}];const money=n=>Number(n||0).toFixed(2);
function image(p){if(p.photo)return '/storage/'+p.photo;let n=p.name.toLowerCase();return '/images/productos/'+(n.includes('coca')?'cocacola.jpg.jpeg':n.includes('pollo')?'saltena-pollo.jpeg':n.includes('queso')?'saltena-queso.jpeg':n.includes('mixta')?'saltena-mixta.jpeg':'saltena-carne.jpeg')}
function renderProducts(){let s=document.getElementById('search').value.toLowerCase(),c=document.getElementById('category').value;document.getElementById('products').innerHTML=products.filter(p=>(!s||p.name.toLowerCase().includes(s))&&(!c||p.category==c)).map(p=>`<button type="button" class="product-card" onclick="add(${p.id})" ${p.stock<1?'disabled':''} title="${p.stock<1?'Sin existencias':'Clic para agregar'}"><img src="${image(p)}" alt=""><span class="product-name">${p.name}</span><span class="muted">Bs ${money(p.price)} · stock ${p.stock}</span><span class="product-hint">${p.stock<1?'Sin existencias':'Clic para agregar'}</span></button>`).join('')||'<p class="muted">No hay productos disponibles.</p>'}
function add(id){let p=products.find(x=>x.id===id),x=cart.find(x=>x.id===id);if(!p||p.stock<1)return showError('Producto sin stock disponible.');if(x){if(x.qty>=p.stock)return showError('No puedes superar el stock disponible.');x.qty++}else cart.push({id,qty:1});renderCart()}
function renderCart(){document.getElementById('cart').innerHTML=cart.map(x=>{let p=products.find(y=>y.id===x.id);return `<div class="cart-line"><span>${p.name}<br><small>${x.qty} × Bs ${money(p.price)}</small></span><span><button class="btn out small" onclick="change(${x.id},-1)">−</button> ${x.qty} <button class="btn out small" onclick="change(${x.id},1)">+</button> <button class="btn out small" onclick="removeItem(${x.id})">×</button></span></div>`}).join('')||'<p class="muted">Agrega productos al carrito.</p>';document.getElementById('total').textContent=money(total());renderPayments()}
function change(id,n){let x=cart.find(y=>y.id===id),p=products.find(y=>y.id===id);if(!x)return;if(n>0&&x.qty>=p.stock)return showError('Stock insuficiente.');x.qty+=n;if(x.qty<1)removeItem(id);else renderCart()}function removeItem(id){cart=cart.filter(x=>x.id!==id);renderCart()}function total(){return cart.reduce((s,x)=>s+products.find(p=>p.id===x.id).price*x.qty,0)}function addPayment(){payments.push({methodId:methods[0]?.id||'',amount:0});renderPayments()}
function renderPayments(){document.getElementById('payments').innerHTML=payments.map((p,i)=>`<div class="formgrid" style="grid-template-columns:1fr 110px auto"><select onchange="payments[${i}].methodId=Number(this.value)">${methods.map(m=>`<option value="${m.id}" ${p.methodId==m.id?'selected':''}>${m.name}</option>`).join('')}</select><input type="number" min="0.01" max="999999.99" step=".01" inputmode="decimal" aria-label="Importe" title="Importe mayor que cero" value="${p.amount||''}" oninput="payments[${i}].amount=Number(this.value)"><button type="button" class="btn out small" onclick="payments.splice(${i},1);renderPayments()">×</button></div>`).join('')}
function showError(msg){let e=document.getElementById('error');e.textContent=msg;e.style.display='block'}
</script>
<script>
/*
 * Confirmar venta: con internet se envía al servidor como siempre (con un UUID
 * para no duplicarla si se reintenta). Si no hay red, la sesión expiró o el
 * servidor no responde, la venta se guarda en esta computadora (IndexedDB) y
 * se sube sola cuando vuelva la conexión (public/js/ventas-offline.js).
 */
const ID_SUCURSAL = {{ (int) $branchId }};
const RUTA_GUARDAR = @json(route('ventas.store', [], false));
const RUTA_HISTORIAL = @json(route('ventas.index', [], false));
const CSRF_PAGINA = @json(csrf_token());
let guardando = false;

function nuevoUuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map(x => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

function mostrarReciboOffline(venta, motivo) {
    const caja = document.getElementById('recibo-offline');
    caja.innerHTML = '';
    const titulo = document.createElement('strong');
    titulo.textContent = 'Venta guardada sin conexión – pendiente de sincronizar';
    const detalle = document.createElement('div');
    detalle.style.marginTop = '6px';
    detalle.textContent = venta.detalles.map(d => `${d.cantidad} × ${d.nombre}`).join(', ')
        + ` · Total Bs ${venta.total} · Código ${venta.uuid.slice(0, 8).toUpperCase()}`;
    const nota = document.createElement('small');
    nota.textContent = motivo;
    caja.append(titulo, detalle, nota);
    caja.style.display = 'block';
}

async function saveSale() {
    if (guardando) return;
    document.getElementById('error').style.display = 'none';
    document.getElementById('recibo-offline').style.display = 'none';
    if (!cart.length) return showError('Agrega al menos un producto.');
    if (Math.abs(payments.reduce((s, p) => s + Number(p.amount || 0), 0) - total()) > .005) return showError('La suma de los pagos debe coincidir con el total.');

    const venta = {
        uuid: nuevoUuid(),
        id_sucursal: ID_SUCURSAL,
        fecha_venta_local: new Date().toISOString(),
        detalles: cart.map(x => { const p = products.find(y => y.id === x.id); return { id_producto: x.id, nombre: p.name, cantidad: x.qty, precio_unitario: money(p.price) }; }),
        pagos: payments.map(p => ({ id_metodo_pago: Number(p.methodId), nombre: (methods.find(m => m.id == p.methodId) || {}).name || '', importe: money(p.amount) })),
        total: money(total()),
    };

    const boton = document.getElementById('btn-confirmar');
    guardando = true;
    boton.disabled = true;
    try {
        let motivo = 'No hay conexión a internet. Se subirá sola cuando vuelva la conexión.';
        if (navigator.onLine) {
            let r = null;
            try {
                r = await fetch(RUTA_GUARDAR, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF_PAGINA },
                    body: JSON.stringify({
                        uuid_cliente: venta.uuid,
                        id_sucursal: venta.id_sucursal,
                        detalles: venta.detalles.map(d => ({ id_producto: d.id_producto, cantidad: d.cantidad })),
                        pagos: venta.pagos.map(p => ({ id_metodo_pago: p.id_metodo_pago, importe: p.importe, verificado: false })),
                    }),
                });
            } catch (e) { r = null; }

            if (r && r.ok) { location.href = RUTA_HISTORIAL; return; }
            if (r && (r.status === 422 || r.status === 403 || r.status === 409)) {
                const d = await r.json().catch(() => ({}));
                return showError(d.message && !d.errors ? d.message : Object.values(d.errors || {}).flat().join(' ') || 'No se pudo registrar la venta.');
            }
            if (r && (r.status === 401 || r.status === 419)) motivo = 'Tu sesión expiró. Vuelve a iniciar sesión para subirla.';
            else if (r) motivo = 'El servidor no respondió correctamente. Se reintentará automáticamente.';
            else motivo = 'Se perdió la conexión al enviar. Se subirá sola cuando vuelva la conexión.';
        }

        if (!window.CupesiOffline) return showError('No se pudo guardar la venta en esta computadora. Revise la conexión e inténtelo de nuevo.');
        await window.CupesiOffline.guardarVenta(Object.assign({}, venta, { id_usuario: window.CUPESI.idUsuario, nombre_usuario: window.CUPESI.nombreUsuario }));
        for (const d of venta.detalles) {
            const p = products.find(y => y.id === d.id_producto);
            if (p) p.stock = Math.max(0, p.stock - d.cantidad);
        }
        cart = [];
        payments = [{ methodId: methods[0]?.id || '', amount: 0 }];
        renderProducts();
        renderCart();
        mostrarReciboOffline(venta, motivo);
    } catch (e) {
        showError('No se pudo guardar la venta: ' + (e && e.message ? e.message : 'error desconocido') + '.');
    } finally {
        guardando = false;
        boton.disabled = false;
    }
}

// El stock que se muestra descuenta las ventas que aún no se sincronizaron.
document.addEventListener('DOMContentLoaded', async () => {
    try {
        const pendientes = await window.CupesiOffline.unidadesPendientes(ID_SUCURSAL);
        for (const p of products) p.stock = Math.max(0, p.stock - (pendientes[p.id] || 0));
        cart = cart.filter(x => (products.find(p => p.id === x.id) || {}).stock >= x.qty);
        renderProducts();
        renderCart();
    } catch (e) { /* sin IndexedDB: se muestra el stock del servidor */ }
});

renderProducts();
renderCart();
</script>
@endsection
