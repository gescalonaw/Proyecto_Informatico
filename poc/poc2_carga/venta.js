// Medición de la venta completa (RNF-R-1: registrar una venta en p95 <= 1 s).
// Cada iteración simula una venta real en caja: escanea 3 productos (GET por código de barras)
// y registra la venta con pago mixto (efectivo + débito). Se mide aparte el POST de la venta.
// Antes: caja abierta en la sede (php artisan poc:caja 2). Lo hace 7_prueba_venta.bat.
// Uso: k6 run -e BASE_URL=http://localhost/pos-multisede/public -e TOKEN=xxx -e SEDE=2 venta.js
//      -e RATE=2 -e DURATION=5m   -> tasa (ventas por segundo) y duración
import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const TOKEN = __ENV.TOKEN || '';
const SEDE = __ENV.SEDE || '2';
const RATE = parseInt(__ENV.RATE || '2', 10);
const DURATION = __ENV.DURATION || '5m';
const N_PRODUCTOS = parseInt(__ENV.PRODUCTOS || '60', 10);

const ventasOk = new Counter('ventas_registradas');
const ventasError = new Counter('ventas_con_error');

const H = { Accept: 'application/json', Authorization: `Bearer ${TOKEN}`, 'X-POS-Location-Id': SEDE };

export const options = {
  scenarios: {
    caja: { executor: 'constant-arrival-rate', rate: RATE, timeUnit: '1s', duration: DURATION, preAllocatedVUs: 20, maxVUs: 100 },
  },
  thresholds: {
    'http_req_duration{name:venta}': ['p(95)<1000'], // RNF-R-1: venta p95 <= 1 s
    'http_req_duration{name:escaneo}': ['p(95)<300'],
    http_req_failed: ['rate<0.01'],
  },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

// Lee id, precio y stock reales desde la API (códigos 7801000000001…) y se queda con N productos
// que tengan stock suficiente en la sede, para que la prueba mida la venta y no rechazos por stock.
export function setup() {
  const productos = [];
  for (let i = 1; i <= 400 && productos.length < N_PRODUCTOS; i++) {
    const codigo = '7801' + String(i).padStart(9, '0');
    const r = http.get(`${BASE_URL}/api/pos/v1/productos?codigo_barras=${codigo}`, { headers: H });
    if (r.status === 200) {
      const p = r.json('data.productos.0');
      if (!p || p.stock < 100) continue;
      productos.push({ id: p.id, precio: p.precio, codigo });
    }
  }
  if (productos.length < 3) {
    throw new Error(`Solo encontré ${productos.length} productos: revisa TOKEN, SEDE y que la caja esté abierta.`);
  }
  console.log(`Productos de prueba: ${productos.length}`);
  return { productos };
}

let yaMostrado = false;

export default function (data) {
  // Escaneo de 3 productos distintos.
  const elegidos = [];
  while (elegidos.length < 3) {
    const p = data.productos[Math.floor(Math.random() * data.productos.length)];
    if (!elegidos.includes(p)) elegidos.push(p);
  }
  for (const p of elegidos) {
    const r = http.get(`${BASE_URL}/api/pos/v1/productos?codigo_barras=${p.codigo}`, { headers: H, tags: { name: 'escaneo' } });
    check(r, { 'escaneo 200': (x) => x.status === 200 });
  }

  // Registro de la venta con pago mixto.
  const total = elegidos.reduce((s, p) => s + p.precio, 0);
  const efectivo = Math.floor(total / 2);
  const body = JSON.stringify({
    items: elegidos.map((p) => ({ producto_id: p.id, cantidad: 1 })),
    pagos: [{ metodo: 'efectivo', monto: efectivo }, { metodo: 'debito', monto: total - efectivo }],
  });
  const res = http.post(`${BASE_URL}/api/pos/v1/venta`, body,
    { headers: Object.assign({ 'Content-Type': 'application/json' }, H), tags: { name: 'venta' } });

  if (res.status === 201) {
    ventasOk.add(1);
  } else {
    ventasError.add(1);
    if (!yaMostrado) {
      yaMostrado = true;
      console.log(`ERROR venta ${res.status}: ${String(res.body).substring(0, 300)}`);
    }
  }
  check(res, { 'venta 201': (r) => r.status === 201 });
}
