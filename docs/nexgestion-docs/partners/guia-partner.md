# Guía del Partner — NexGestión CRM

---

## ¿Qué es ser partner de NexGestión?

Como partner, **distribuyes licencias** de NexGestión CRM a tus clientes, generando ingresos recurrentes. Tú controlas la relación con el cliente. ForgeNEX te proporciona la plataforma, el soporte de segundo nivel y la facturación.

---

## Modelo de negocio

### Ingresos por cliente

| Concepto | Tú recibes | Cuándo |
|----------|-----------|--------|
| **Implantación** | 100 € | Pago único por alta |
| **Licencia mensual (Opción A)** | 20 €/mes | Recurrente, por cliente activo |
| **Licencia mensual (Opción B)** | 0 €/mes | Soporte lo da ForgeNEX |

### Ejemplo de rentabilidad

| Clientes | Implantación (año 1) | Recurrente (Opción A) | **Total año 1** |
|----------|----------------------|----------------------|-----------------|
| 5 | 500 € | 100 €/mes | **1.700 €** |
| 10 | 1.000 € | 200 €/mes | **3.400 €** |
| 25 | 2.500 € | 500 €/mes | **8.500 €** |
| 50 | 5.000 € | 1.000 €/mes | **17.000 €** |

### Ingresos adicionales

- **Venta de módulos** en la tienda (tú fijas el precio)
- **Servicios propios**: formación, personalización, consultoría (los facturas tú directamente)
- **Upselling**: diseño web, SEO, mantenimiento informático (ForgeNEX tiene servicios complementarios)

---

## Cómo funciona

### Arquitectura

```
Tú (Partner)
├── Tu propia VPS o servidor
├── docker/infra/ ← MariaDB + Redis (ForgeNEX proporciona)
├── docker/tenants/
│   ├── cliente1 ← Contenedor independiente
│   ├── cliente2 ← Contenedor independiente
│   └── ...
├── docker/control_plane/ ← Tu panel de gestión
└── docker/store/ ← Tienda de módulos (opcional)
```

### Ciclo de un cliente

1. **Captas** al cliente
2. **Despliegas** su instancia (`python deploy_crm.py`)
3. **Implantas**: configuras el CRM, importas datos, formas al cliente
4. **Soportas**: atiendes sus dudas (si elegiste Opción A)
5. **Cobras**: ForgeNEX factura al cliente y te liquida mensualmente

---

## Requisitos técnicos

### Infraestructura mínima

- **VPS** con 4 GB RAM, 2 vCPU, 40 GB SSD
- **Docker** y **Docker Compose** instalados
- **Dominio** para el panel de control
- **Subdominios** para cada tenant (wildcard recomendado)

### Software necesario

```bash
# En tu VPS:
- Linux (Ubuntu 22.04+ recomendado)
- Docker + Docker Compose
- Git
- Python 3.10+
```

---

## Despliegue

### 1. Clonar el repositorio

```bash
git clone <repo-url> nexgestion
cd nexgestion/docker
```

### 2. Desplegar infraestructura

```bash
# MariaDB + Redis compartidos
cd infra
docker compose up -d
```

### 3. Desplegar panel de control

```bash
cd ../control_plane
python deploy_control.py
```

Esto arranca tu panel en `https://panel.<tu-dominio>.com`.

### 4. Crear un tenant (cliente)

```bash
python deploy_crm.py \
  --name "Nombre Cliente" \
  --domain "cliente.tudominio.com" \
  --admin-email "admin@cliente.com"
```

En ~2 minutos el tenant está listo.

### 5. Actualizar tenants

```bash
python update_tenants.py
```

---

## Panel de Control

Desde `https://panel.<tu-dominio>.com` gestionas:

| Sección | Funcionalidad |
|---------|---------------|
| **Dashboard** | Tenants activos, estado, métricas |
| **Tenants** | Crear, suspender, eliminar clientes |
| **Facturación** | Comisiones, ledger mensual |
| **Módulos** | Sincronizar catálogo de módulos |
| **Store** | Gestionar tienda de módulos |

---

## Las dos opciones de soporte

### Opción A — Soporte propio (recomendado)

- Tú atiendes al cliente en primer nivel
- ForgeNEX te da soporte de **segundo nivel** (bugs, actualizaciones, incidencias técnicas)
- Recibes los 20 €/mes por cliente
- **Ventaja**: conoces mejor a tu cliente, fidelizas, puedes venderle más servicios

### Opción B — Soporte de ForgeNEX

- ForgeNEX atiende directamente al cliente
- Tú solo haces la venta e implantación inicial
- No recibes el recurrente mensual
- **Ventaja**: menos carga de trabajo

---

## Perfil del partner ideal

- **Agencias de desarrollo web/software** con cartera de PYMEs
- **Consultorías TIC** que ya dan soporte a empresas
- **Autónomos tech** que quieren ingresos recurrentes
- **Empresas de mantenimiento informático** que buscan añadir CRM a su oferta

---

## Lo que ForgeNEX te proporciona

1. **Software completo** — CRM + portal cliente + facturación
2. **Panel de control** — gestiona todos tus clientes desde un solo sitio
3. **Despliegue automatizado** — 1 comando = 1 cliente nuevo
4. **Código abierto** — auditable, modificable, extensible
5. **Tienda de módulos** — vende extensiones propias
6. **Comisiones automáticas** — ledger mensual transparente
7. **Sin ataduras SaaS** — tú controlas tu infraestructura
8. **IA agentica** — API gobernada por scopes, con el razonamiento fuera del CRM
9. **Marca blanca** — temas visuales personalizables
10. **Soporte de segundo nivel** — ForgeNEX respalda tus incidencias técnicas

---

## Preguntas frecuentes de nuevos partners

**¿Necesito ser programador?**
No es imprescindible. El despliegue está automatizado con scripts. Si quieres crear módulos o personalizar, sí necesitarás conocimientos de PHP.

**¿Puedo ponerle mi logo y colores?**
Sí. Los temas visuales permiten personalizar colores. La marca "NexGestión by ForgeNEX" aparece en el footer.

**¿Quién factura al cliente?**
ForgeNEX. Tú recibes tu parte mediante liquidación mensual.

**¿Puedo vender módulos que yo desarrolle?**
Sí. La tienda de módulos permite a partners publicar extensiones de pago.

**¿Qué pasa si un cliente deja de pagar?**
El CRM sigue funcionando. El cliente tiene el código. Pierde soporte y actualizaciones.

**¿Hay exclusividad territorial?**
No. El modelo es abierto.

---

## Primeros pasos como partner

1. Solicita acceso al programa de partners
2. Prepara tu VPS
3. Despliega el panel de control
4. Crea un tenant de prueba
5. Familiarízate con el CRM (usa el [manual de usuario](../manuales/manual-usuario.md))
6. Prepara tu discurso comercial (consulta [argumentario de ventas](../ventas/argumentario.md))
7. Empieza a captar clientes
