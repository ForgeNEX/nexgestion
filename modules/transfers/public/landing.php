<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/db.php';
require_once dirname(__DIR__, 3) . '/helpers.php';
require_once __DIR__ . '/../lib.php';

$catalog = transfers_catalog($pdo);
$locations = $catalog['locations'];
$vehicles = $catalog['vehicles'];
$errors = [];
$quote = null;
$reservation = null;
$paymentCheckoutUrl = '';
$intent = trim((string) ($_POST['intent'] ?? ''));
$values = [
    'origin_location_id' => (int) ($_POST['origin_location_id'] ?? ($locations[0]['id'] ?? 0)),
    'destination_location_id' => (int) ($_POST['destination_location_id'] ?? ($locations[1]['id'] ?? 0)),
    'travel_date' => trim((string) ($_POST['travel_date'] ?? date('Y-m-d', strtotime('+1 day')))),
    'travel_time' => trim((string) ($_POST['travel_time'] ?? '10:00')),
    'trip_type' => transfers_trip_type((string) ($_POST['trip_type'] ?? 'one-way')),
    'return_date' => trim((string) ($_POST['return_date'] ?? date('Y-m-d', strtotime('+2 day')))),
    'return_time' => trim((string) ($_POST['return_time'] ?? '18:00')),
    'origin_reference' => trim((string) ($_POST['origin_reference'] ?? '')),
    'destination_reference' => trim((string) ($_POST['destination_reference'] ?? '')),
    'return_origin_reference' => trim((string) ($_POST['return_origin_reference'] ?? '')),
    'return_destination_reference' => trim((string) ($_POST['return_destination_reference'] ?? '')),
    'passengers' => (int) ($_POST['passengers'] ?? 2),
    'vehicle_id' => (int) ($_POST['vehicle_id'] ?? 0),
    'customer_name' => trim((string) ($_POST['customer_name'] ?? '')),
    'customer_email' => strtolower(trim((string) ($_POST['customer_email'] ?? ''))),
    'customer_phone' => trim((string) ($_POST['customer_phone'] ?? '')),
    'payment_method' => strtolower(trim((string) ($_POST['payment_method'] ?? 'on_arrival'))),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_require_same_origin_for_public_write('html');
    try {
        if ($intent === 'quote') {
            $quote = transfers_quote($pdo, $values['origin_location_id'], $values['destination_location_id'], $values['travel_date'], $values['travel_time'], $values['passengers'], $values['trip_type'], $values['return_date'], $values['return_time']);
            if ($values['vehicle_id'] <= 0 && !empty($quote['vehicles'][0]['id'])) {
                $values['vehicle_id'] = (int) $quote['vehicles'][0]['id'];
            }
        } elseif ($intent === 'reserve') {
            if (!isset($_POST['consent'])) {
                throw new InvalidArgumentException('Acepta el uso de los datos para gestionar la reserva.');
            }
            $onlinePayment = in_array($values['payment_method'], ['card', 'bizum'], true);
            if ($onlinePayment && (!function_exists('app_payments') || !app_payments()->isEnabled())) {
                throw new InvalidArgumentException('El pago online no está disponible ahora. Selecciona pago a la llegada.');
            }
            $reservation = transfers_create_reservation($pdo, [
                'customer_name' => $values['customer_name'],
                'customer_email' => $values['customer_email'],
                'customer_phone' => $values['customer_phone'],
                'origin_location_id' => $values['origin_location_id'],
                'destination_location_id' => $values['destination_location_id'],
                'travel_date' => $values['travel_date'],
                'travel_time' => $values['travel_time'],
                'trip_type' => $values['trip_type'],
                'return_date' => $values['return_date'],
                'return_time' => $values['return_time'],
                'origin_reference' => $values['origin_reference'],
                'destination_reference' => $values['destination_reference'],
                'return_origin_reference' => $values['return_origin_reference'],
                'return_destination_reference' => $values['return_destination_reference'],
                'passengers' => $values['passengers'],
                'vehicle_id' => $values['vehicle_id'],
                'source_channel' => 'public',
                'status' => $onlinePayment ? 'pending' : 'confirmed',
                'payment_status' => $onlinePayment ? 'pending' : 'on_arrival',
                'payment_method' => $values['payment_method'],
            ]);
            if ($onlinePayment) {
                $payment = transfers_start_payment_checkout(
                    $pdo,
                    array_merge($reservation, ['customer_name' => $values['customer_name'], 'customer_email' => $values['customer_email']]),
                    $values['payment_method'],
                    app_public_url('transfers', ['payment' => 'success', 'reservation_id' => (int) $reservation['id']]),
                    app_public_url('transfers', ['payment' => 'cancel', 'reservation_id' => (int) $reservation['id']])
                );
                if (!($payment['ok'] ?? false)) {
                    $errors[] = (string) ($payment['error'] ?? 'No se pudo iniciar el pago.');
                } else {
                    $paymentCheckoutUrl = (string) ($payment['checkout_url'] ?? '');
                }
            }
        } else {
            $errors[] = 'Solicitud no válida.';
        }
    } catch (Throwable $e) {
        if ($e instanceof InvalidArgumentException) {
            $errors[] = $e->getMessage();
        } else {
            error_log('transfers public landing: ' . $e->getMessage());
            $errors[] = 'No se pudo completar la solicitud. Inténtalo de nuevo.';
        }
    }
}

if (!$reservation && !empty($_GET['reservation_id'])) {
    $reservation = transfers_reservation($pdo, (int) $_GET['reservation_id']);
}

$publicUrl = app_public_url('transfers');
$minDate = date('Y-m-d');
$locationOptions = '';
foreach ($locations as $location) {
    $id = (int) ($location['id'] ?? 0);
    $selectedOrigin = $id === $values['origin_location_id'] ? ' selected' : '';
    $selectedDestination = $id === $values['destination_location_id'] ? ' selected' : '';
    $label = s((string) ($location['name'] ?? ''));
    $locationOptions .= '<option value="' . $id . '"' . $selectedOrigin . '>' . $label . '</option>';
}
$destinationOptions = '';
foreach ($locations as $location) {
    $id = (int) ($location['id'] ?? 0);
    $selected = $id === $values['destination_location_id'] ? ' selected' : '';
    $destinationOptions .= '<option value="' . $id . '"' . $selected . '>' . s((string) ($location['name'] ?? '')) . '</option>';
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Transfers · Reserva tu vehículo</title>
<script defer src="<?php echo s(app_path('assets/vendor/alpine/alpine.min.js?v=1')); ?>"></script>
<style>
:root{--ink:#10242c;--muted:#5b7078;--paper:#f5f2eb;--card:#fffdf8;--brand:#0f766e;--brand-dark:#115e59;--accent:#e6a13a;--line:#d9e2de}*{box-sizing:border-box}body{margin:0;background:radial-gradient(circle at 80% 0,#dcefe9 0,transparent 34%),var(--paper);color:var(--ink);font-family:Inter,ui-sans-serif,system-ui,-apple-system,sans-serif}.shell{max-width:1120px;margin:0 auto;padding:28px 20px 54px}.top{display:flex;justify-content:space-between;gap:20px;align-items:center;margin-bottom:44px}.eyebrow{font-size:11px;letter-spacing:.18em;text-transform:uppercase;font-weight:800;color:var(--brand)}.brand{font-size:20px;font-weight:900;letter-spacing:-.04em}.top-note{font-size:13px;color:var(--muted)}.hero{display:grid;grid-template-columns:1.02fr .98fr;gap:34px;align-items:center}.hero h1{font-size:clamp(42px,7vw,78px);line-height:.94;letter-spacing:-.07em;margin:12px 0 20px}.hero p{font-size:18px;line-height:1.55;color:var(--muted);max-width:570px}.chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:26px}.chip{border:1px solid var(--line);border-radius:999px;padding:8px 12px;background:rgba(255,255,255,.6);font-size:12px;color:var(--muted)}.booking-card{background:var(--card);border:1px solid var(--line);border-radius:28px;padding:24px;box-shadow:0 24px 70px rgba(16,36,44,.13)}.card-head{display:flex;justify-content:space-between;align-items:flex-start;gap:18px;margin-bottom:20px}.card-head h2{margin:0;font-size:25px;letter-spacing:-.04em}.card-head span{font-size:12px;color:var(--muted);text-align:right}.grid{display:grid;gap:13px}.grid.two{grid-template-columns:1fr 1fr}.label{font-size:12px;font-weight:700;color:var(--muted)}.input,.select{width:100%;margin-top:6px;padding:12px 13px;border:1px solid var(--line);border-radius:12px;background:#fff;color:var(--ink);font:inherit}.button{width:100%;border:0;border-radius:13px;padding:14px 16px;background:var(--brand);color:#fff;font-weight:800;font-size:14px;cursor:pointer}.button:hover{background:var(--brand-dark)}.error,.success{padding:12px 13px;border-radius:13px;font-size:13px;margin-bottom:14px}.error{background:#fff0ed;color:#a23d2f;border:1px solid #f0b9ae}.success{background:#e7f6ed;color:#166534;border:1px solid #a7dfb8}.quote{margin-top:18px;border-top:1px solid var(--line);padding-top:18px}.quote h3{margin:0 0 10px;font-size:18px}.vehicle{display:flex;align-items:flex-start;gap:10px;border:1px solid var(--line);border-radius:15px;padding:12px;margin-top:8px}.vehicle:has(input:checked){border-color:var(--brand);background:#edf8f5}.vehicle input{margin-top:4px;accent-color:var(--brand)}.vehicle strong{display:block}.vehicle small{display:block;margin-top:3px;color:var(--muted)}.price{margin-left:auto;font-weight:900;color:var(--brand);white-space:nowrap}.legal{font-size:11px;line-height:1.45;color:var(--muted)}.foot{margin-top:38px;display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.foot article{padding:18px;border-top:2px solid var(--brand)}.foot strong{display:block;margin-bottom:4px}.foot span{font-size:13px;color:var(--muted)}[x-cloak]{display:none!important}@media(max-width:820px){.hero{grid-template-columns:1fr}.top{margin-bottom:28px}.foot{grid-template-columns:1fr}.hero h1{font-size:56px}}@media(max-width:540px){.grid.two{grid-template-columns:1fr}.shell{padding-inline:14px}.booking-card{padding:18px;border-radius:22px}}
</style>
<style>
.hero-copy{align-self:center}.hero-copy .button{max-width:260px;margin-top:28px;text-align:center}
.modal-shell{position:fixed;inset:0;z-index:50;display:flex;align-items:center;justify-content:center;padding:18px;background:rgba(16,36,44,.54);overflow:auto}
.modal-shell[x-cloak]{display:none!important}.modal-shell.is-server-open[x-cloak]{display:flex!important}
.modal-dialog{width:min(100%,680px);max-height:calc(100vh - 36px);overflow:auto;background:var(--card);border:1px solid var(--line);border-radius:28px;padding:24px;box-shadow:0 30px 90px rgba(16,36,44,.28)}
.modal-close{width:36px;height:36px;border:1px solid var(--line);border-radius:999px;background:transparent;color:var(--muted);font-size:24px;line-height:1;cursor:pointer}.modal-close:hover{color:var(--ink);border-color:var(--brand)}
.wizard-steps{display:flex;gap:8px;margin:0 0 20px}.wizard-step{flex:1;padding:8px 10px;border-radius:999px;background:#edf1ef;color:var(--muted);font-size:11px;font-weight:800;text-align:center}.wizard-step.is-active{background:#dcefe9;color:var(--brand-dark)}
.step-back{border:0;background:transparent;color:var(--brand-dark);font-size:12px;font-weight:800;padding:0;cursor:pointer}.step-back:hover{text-decoration:underline}
body.modal-open{overflow:hidden}@media(max-width:540px){.modal-dialog{padding:18px;border-radius:22px}.modal-shell{padding:10px}}
</style>
</head>
<body>
<main class="shell" x-data="{passengers:<?php echo max(1, min(11, $values['passengers'])); ?>,tripType:'<?php echo s($values['trip_type']); ?>',modalOpen:<?php echo ($quote || $reservation || $errors) ? 'true' : 'false'; ?>,currentStep:<?php echo $reservation ? 3 : ($quote ? 2 : 1); ?>,lastActiveElement:null,open(){this.lastActiveElement=document.activeElement;this.modalOpen=true;document.body.classList.add('modal-open');this.$nextTick(()=>{if(this.$refs.firstField)this.$refs.firstField.focus()})},close(){this.modalOpen=false;document.body.classList.remove('modal-open');this.$nextTick(()=>{if(this.lastActiveElement)this.lastActiveElement.focus()})}}" x-init="if(modalOpen) document.body.classList.add('modal-open')" @keydown.escape.window="close()">
  <header class="top"><div><div class="brand">NEX Transfers</div><div class="eyebrow">Movilidad privada en Mallorca</div></div><div class="top-note">Reserva directa · atención local</div></header>
  <section class="hero">
    <div class="hero-copy"><div class="eyebrow">Del aeropuerto a tu destino</div><h1>Tu viaje empieza con calma.</h1><p>Consulta disponibilidad, elige el vehículo y deja la reserva lista en pocos pasos. El equipo la verá al instante en el CRM.</p><div class="chips"><span class="chip">Vehículos privados</span><span class="chip">Hasta 11 pasajeros</span><span class="chip">Precio transparente</span></div><button type="button" class="button" x-ref="openButton" @click="open()">Cotizar mi transfer</button></div>
    <div class="modal-shell <?php echo ($quote || $reservation || $errors) ? 'is-server-open' : ''; ?>" x-cloak x-show="modalOpen" x-transition.opacity @click.self="close()">
      <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="transfers-dialog-title" @click.stop>
      <div class="card-head"><div><div class="eyebrow">Reserva tu transfer</div><h2 id="transfers-dialog-title">Cotiza tu trayecto</h2></div><button type="button" class="modal-close" aria-label="Cerrar reserva" @click="close()">×</button></div>
      <div class="wizard-steps" aria-label="Progreso de la reserva"><span class="wizard-step" :class="{'is-active': currentStep === 1}">1 · Trayecto</span><span class="wizard-step" :class="{'is-active': currentStep === 2}">2 · Vehículo y datos</span><span class="wizard-step" :class="{'is-active': currentStep === 3}">3 · Confirmación</span></div>
      <?php foreach ($errors as $error): ?><div class="error" role="alert"><?php echo s($error); ?></div><?php endforeach; ?>
      <?php if ($reservation): ?><div x-show="currentStep === 3" x-transition class="success" role="status"><strong>Reserva recibida.</strong><br>Referencia #<?php echo (int) $reservation['id']; ?> · <?php echo s((string) ($reservation['quote']['origin']['name'] ?? $reservation['origin_text'] ?? '')); ?> → <?php echo s((string) ($reservation['quote']['destination']['name'] ?? $reservation['destination_text'] ?? '')); ?><br><?php echo (($reservation['payment_status'] ?? 'on_arrival') === 'paid') ? 'Pago confirmado.' : 'El equipo de Transfers ya puede gestionarla.'; ?><?php if ($paymentCheckoutUrl !== ''): ?><br><a class="button" style="display:inline-block;text-align:center;margin-top:12px;text-decoration:none" href="<?php echo s($paymentCheckoutUrl); ?>">Continuar al pago</a><?php endif; ?><button type="button" class="button" style="margin-top:12px;background:var(--brand-dark)" @click="close()">Cerrar</button></div><?php endif; ?>
      <?php if (!$reservation): ?>
      <div x-show="currentStep === 1" x-transition>
      <form method="post" action="<?php echo s($publicUrl); ?>" class="grid">
        <input type="hidden" name="intent" value="quote">
        <div class="grid two"><label class="label">Origen<select x-ref="firstField" name="origin_location_id" required class="select"><?php echo $locationOptions; ?></select></label><label class="label">Destino<select name="destination_location_id" required class="select"><?php echo $destinationOptions; ?></select></label></div>
        <fieldset class="grid" style="border:0;padding:0;margin:0"><legend class="label">Tipo de trayecto</legend><div class="grid two"><label class="vehicle" style="margin:0"><input type="radio" name="trip_type" value="one-way" x-model="tripType" <?php echo $values['trip_type'] === 'one-way' ? 'checked' : ''; ?>><span><strong>Solo ida</strong><small>Un trayecto directo</small></span></label><label class="vehicle" style="margin:0"><input type="radio" name="trip_type" value="round-trip" x-model="tripType" <?php echo $values['trip_type'] === 'round-trip' ? 'checked' : ''; ?>><span><strong>Ida y vuelta</strong><small>Dos trayectos coordinados</small></span></label></div></fieldset>
        <div class="grid two"><label class="label">Fecha de ida<input type="date" name="travel_date" min="<?php echo s($minDate); ?>" value="<?php echo s($values['travel_date']); ?>" required class="input"></label><label class="label">Hora de ida<input type="time" name="travel_time" value="<?php echo s($values['travel_time']); ?>" required class="input"></label></div>
        <div class="grid two" x-cloak x-show="tripType === 'round-trip'"><label class="label">Fecha de vuelta<input type="date" name="return_date" min="<?php echo s($minDate); ?>" value="<?php echo s($values['return_date']); ?>" :required="tripType === 'round-trip'" class="input"></label><label class="label">Hora de vuelta<input type="time" name="return_time" value="<?php echo s($values['return_time']); ?>" :required="tripType === 'round-trip'" class="input"></label></div>
        <div class="grid two"><label class="label">Punto exacto de origen <small>(si no es aeropuerto)<input name="origin_reference" maxlength="255" value="<?php echo s($values['origin_reference']); ?>" class="input"></label><label class="label">Punto exacto de destino <small>(si no es aeropuerto)<input name="destination_reference" maxlength="255" value="<?php echo s($values['destination_reference']); ?>" class="input"></label></div>
        <div class="grid two" x-cloak x-show="tripType === 'round-trip'"><label class="label">Recogida de vuelta <small>(si no es aeropuerto)<input name="return_origin_reference" maxlength="255" value="<?php echo s($values['return_origin_reference']); ?>" :required="tripType === 'round-trip'" class="input"></label><label class="label">Destino de vuelta <small>(si no es aeropuerto)<input name="return_destination_reference" maxlength="255" value="<?php echo s($values['return_destination_reference']); ?>" :required="tripType === 'round-trip'" class="input"></label></div>
        <label class="label">Pasajeros <span x-text="passengers"></span><input type="range" name="passengers" min="1" max="11" x-model.number="passengers" value="<?php echo (int) $values['passengers']; ?>" class="input" style="padding:5px 0"></label>
        <button class="button" type="submit">Ver vehículos y precio</button>
      </form>
      </div>
      <?php if ($quote): ?>
      <div x-show="currentStep === 2" x-transition class="quote"><button type="button" class="step-back" @click="currentStep=1">← Cambiar trayecto</button><h3 style="margin-top:12px">Opciones disponibles</h3><p style="margin:0;color:var(--muted);font-size:13px"><?php echo s($quote['origin']['name']); ?> → <?php echo s($quote['destination']['name']); ?> · <?php echo s($quote['date']); ?> a las <?php echo s($quote['time']); ?><?php echo $quote['trip_type'] === 'round-trip' ? ' · vuelta ' . s($quote['return_date']) . ' a las ' . s($quote['return_time']) : ''; ?></p>
        <?php if ($quote['vehicles'] === []): ?><div class="error" style="margin-top:12px">No hay vehículo libre en ambos horarios. Prueba otra hora.</div><?php else: ?><form method="post" action="<?php echo s($publicUrl); ?>" class="grid" style="margin-top:12px"><input type="hidden" name="intent" value="reserve"><input type="hidden" name="origin_location_id" value="<?php echo (int) $values['origin_location_id']; ?>"><input type="hidden" name="destination_location_id" value="<?php echo (int) $values['destination_location_id']; ?>"><input type="hidden" name="travel_date" value="<?php echo s($values['travel_date']); ?>"><input type="hidden" name="travel_time" value="<?php echo s($values['travel_time']); ?>"><input type="hidden" name="trip_type" value="<?php echo s($values['trip_type']); ?>"><input type="hidden" name="return_date" value="<?php echo s($values['return_date']); ?>"><input type="hidden" name="return_time" value="<?php echo s($values['return_time']); ?>"><input type="hidden" name="origin_reference" value="<?php echo s($values['origin_reference']); ?>"><input type="hidden" name="destination_reference" value="<?php echo s($values['destination_reference']); ?>"><input type="hidden" name="return_origin_reference" value="<?php echo s($values['return_origin_reference']); ?>"><input type="hidden" name="return_destination_reference" value="<?php echo s($values['return_destination_reference']); ?>"><input type="hidden" name="passengers" value="<?php echo (int) $values['passengers']; ?>">
          <?php foreach ($quote['vehicles'] as $vehicle): ?><label class="vehicle"><input type="radio" name="vehicle_id" value="<?php echo (int) $vehicle['id']; ?>" <?php echo (int) $vehicle['id'] === $values['vehicle_id'] ? 'checked' : ''; ?> required><span><strong><?php echo s($vehicle['name']); ?></strong><small><?php echo (int) $vehicle['capacity']; ?> plazas · <?php echo s($vehicle['description']); ?></small></span><span class="price"><?php echo transfers_eur((float) $vehicle['price']); ?></span></label><?php endforeach; ?>
          <div class="grid two"><label class="label">Nombre<input name="customer_name" required maxlength="190" value="<?php echo s($values['customer_name']); ?>" class="input"></label><label class="label">Teléfono<input name="customer_phone" required value="<?php echo s($values['customer_phone']); ?>" class="input"></label></div><label class="label">Email<input type="email" name="customer_email" value="<?php echo s($values['customer_email']); ?>" class="input"></label><label class="label">Forma de pago<select name="payment_method" class="select"><option value="on_arrival" <?php echo $values['payment_method'] === 'on_arrival' ? 'selected' : ''; ?>>Pago a la llegada</option><option value="card" <?php echo $values['payment_method'] === 'card' ? 'selected' : ''; ?>>Tarjeta online</option><option value="bizum" <?php echo $values['payment_method'] === 'bizum' ? 'selected' : ''; ?>>Bizum online</option></select></label><label class="legal"><input type="checkbox" name="consent" value="1" required> Acepto que el equipo use estos datos para gestionar la reserva.</label><button class="button" type="submit">Confirmar reserva</button>
        </form><?php endif; ?>
      </div>
      <?php endif; ?>
      <?php endif; ?>
      </section>
    </div>
  </section>
  <section class="foot"><article><strong>Conductores y vehículos</strong><span>La operación se asigna desde el panel del CRM.</span></article><article><strong>Disponibilidad real</strong><span>Los bloqueos operativos se respetan en la cotización.</span></article><article><strong>Atención humana</strong><span>El equipo recibe la reserva con sus datos de contacto.</span></article></section>
</main>
</body>
</html>
