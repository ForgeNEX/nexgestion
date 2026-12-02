<?php
/**
 * Copyright (c) 2026 ForgeNEX (https://forgenex.com | https://nexgestion.es)
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * Licensed under the GNU Affero General Public License v3.0 (AGPL-3.0).
 */

/**
 * PORTAL PÚBLICO DE RESERVAS
 */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../src/Booking/BookingProfileManager.php';
require_once __DIR__ . '/../src/Booking/BookingResourceService.php';

$services = [];
$profilePayload = [
    'profile' => 'generic',
    'label' => 'Reservas genéricas',
];
$capabilities = [
    'active_capabilities' => [],
    'ui' => ['mode' => 'generic'],
];
$resourceGroups = [];
try {
    $stmt = $pdo->query('SELECT * FROM booking_services WHERE is_active = 1 ORDER BY sort_order ASC, id ASC');
    $services = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    $profileManager = new \App\Booking\BookingProfileManager($pdo);
    $profilePayload = $profileManager->getProfilePayload();
    $capabilities = $profileManager->getCapabilitiesPayload();
    if (($profilePayload['profile'] ?? 'generic') === 'restaurant') {
        $resourceService = new \App\Booking\BookingResourceService($pdo);
        $resourceGroups = (array) (($resourceService->listGroups('restaurant', true)['data']['items'] ?? []));
    }
} catch (Throwable $e) {
    die("Error al cargar los servicios.");
}

$activeCapabilities = (array) ($capabilities['active_capabilities'] ?? []);
$uiConfig = (array) ($capabilities['ui'] ?? []);
$profileCode = (string) ($profilePayload['profile'] ?? 'generic');
$isRestaurantProfile = $profileCode === 'restaurant';
$serviceCount = count($services);
$defaultService = $services[0] ?? null;
$restaurantUseExperienceSelector = $isRestaurantProfile && $serviceCount > 1;
$publicTitle = $isRestaurantProfile ? 'Reserva tu mesa' : 'Reserva tu cita';
$publicSubtitle = $isRestaurantProfile
    ? ($restaurantUseExperienceSelector
        ? 'Elige experiencia o turno, indica cuántos seréis y selecciona el mejor horario.'
        : 'Indica cuántos seréis y selecciona el mejor horario para vuestra mesa.')
    : 'Selecciona un servicio y elige el horario que mejor te venga.';
$publicFooter = $isRestaurantProfile ? 'Powered by NEXGestion Restaurant Booking' : 'Powered by NEXGestion Booking';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo s($publicTitle); ?></title>
    <link rel="stylesheet" href="<?php echo app_asset_url('assets/css/compiled.css'); ?>">
    <script defer src="<?php echo app_asset_url('assets/vendor/alpine/alpine.min.js?v=1'); ?>"></script>
    <link href="<?php echo app_asset_url('assets/vendor/fontawesome/css/all.min.css?v=1'); ?>" rel="stylesheet">
    <style>
        body { font-family: Inter, 'Segoe UI', Roboto, Arial, sans-serif; background-color: #f8fafc; color: #0f172a; }
        .hide-scroll::-webkit-scrollbar { display: none; }
        .hide-scroll { -ms-overflow-style: none; scrollbar-width: none; }
        .step-transition { transition: all 0.4s ease-in-out; }
        .booking-date-popover-shadow { box-shadow: 0 24px 60px rgba(15, 23, 42, 0.16); }
    </style>
</head>
<body class="antialiased min-h-screen flex flex-col items-center justify-center p-4 py-10"
      x-data="bookingApp()">

    <div class="w-full max-w-3xl bg-white rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden border border-slate-100 flex flex-col relative">
        
        <!-- Header -->
        <div class="bg-slate-900 text-white p-6 md:p-8 text-center relative overflow-hidden">
            <div class="absolute top-0 right-0 -mr-16 -mt-16 w-48 h-48 bg-indigo-500 rounded-full blur-3xl opacity-20"></div>
            <div class="absolute bottom-0 left-0 -ml-16 -mb-16 w-48 h-48 bg-blue-500 rounded-full blur-3xl opacity-20"></div>
            <div class="relative z-10">
                <div class="w-16 h-16 mx-auto bg-white/10 backdrop-blur rounded-2xl flex items-center justify-center mb-4">
                    <i class="fa-regular fa-calendar-check text-3xl"></i>
                </div>
                <h1 class="text-2xl md:text-3xl font-bold tracking-tight mb-2"><?php echo s($publicTitle); ?></h1>
                <p class="text-slate-300 text-sm md:text-base"><?php echo s($publicSubtitle); ?></p>
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="bg-slate-50 border-b border-slate-100 px-6 py-4">
            <div class="flex justify-between items-center relative">
                <div class="absolute left-0 top-1/2 -translate-y-1/2 w-full h-1 bg-slate-200 z-0 rounded-full"></div>
                <div class="absolute left-0 top-1/2 -translate-y-1/2 h-1 bg-indigo-600 z-0 rounded-full transition-all duration-500" :style="'width: ' + ((step - 1) * 50) + '%'"></div>
                
                <div class="relative z-10 w-8 h-8 rounded-full flex items-center justify-center font-bold text-sm transition-colors duration-300" :class="step >= 1 ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-400'">1</div>
                <div class="relative z-10 w-8 h-8 rounded-full flex items-center justify-center font-bold text-sm transition-colors duration-300" :class="step >= 2 ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-400'">2</div>
                <div class="relative z-10 w-8 h-8 rounded-full flex items-center justify-center font-bold text-sm transition-colors duration-300" :class="step >= 3 ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-400'">3</div>
            </div>
            <div class="flex justify-between text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-2 px-1">
                <span :class="step >= 1 ? 'text-indigo-600' : ''"><?php echo $isRestaurantProfile ? ($restaurantUseExperienceSelector ? 'Experiencia' : 'Mesa') : 'Servicio'; ?></span>
                <span :class="step >= 2 ? 'text-indigo-600' : ''"><?php echo $isRestaurantProfile ? 'Horario' : 'Fecha'; ?></span>
                <span :class="step >= 3 ? 'text-indigo-600' : ''"><?php echo $isRestaurantProfile ? 'Datos' : 'Datos'; ?></span>
            </div>
        </div>

        <!-- Body Content -->
        <div class="p-6 md:p-8 flex-1 min-h-[400px]">
            
            <!-- Error Message -->
            <div x-show="errorMsg" style="display:none;" class="mb-6 p-4 bg-red-50 text-red-700 rounded-xl border border-red-100 flex items-start gap-3">
                <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                <p class="text-sm font-medium" x-text="errorMsg"></p>
            </div>

            <!-- STEP 1: SERVICES -->
            <div x-show="step === 1" x-transition.opacity.duration.300ms class="space-y-4">
                <?php if ($isRestaurantProfile && !$restaurantUseExperienceSelector): ?>
                    <div class="bg-slate-50 border border-slate-100 rounded-3xl p-6 md:p-8 space-y-6">
                        <div>
                            <h2 class="text-xl font-bold text-slate-900 mb-2">Reserva para tu mesa</h2>
                            <p class="text-sm text-slate-600">Primero indícanos cuántas personas vendréis. Después podrás elegir el día y la hora disponible.</p>
                        </div>
                        <?php if (!empty($activeCapabilities['party_size'])): ?>
                            <div>
                                <label class="block text-sm font-bold text-slate-700 mb-3">Número de comensales</label>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                    <template x-for="size in partySizeOptions" :key="'intro-' + size">
                                        <button
                                            @click="partySize = size; if (selectedDate) fetchSlots()"
                                            type="button"
                                            :class="partySize === size ? 'bg-indigo-600 text-white border-indigo-600 shadow-md' : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-300 hover:bg-slate-50'"
                                            class="py-3 px-2 rounded-xl border text-sm font-bold transition-all"
                                        >
                                            <span x-text="size + (size === 1 ? ' persona' : ' personas')"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ($isRestaurantProfile && !empty($resourceGroups)): ?>
                            <div>
                                <label class="block text-sm font-bold text-slate-700 mb-3">Zona preferida</label>
                                <select x-model.number="preferredGroupId" data-core-select data-core-select-search="false" data-core-select-placeholder="Zona preferida" class="w-full rounded-md border border-slate-200 bg-white px-3 py-3 text-sm font-medium text-slate-700">
                                    <option value="0">Cualquier zona</option>
                                    <?php foreach ($resourceGroups as $group): ?>
                                        <option value="<?php echo (int) ($group['id'] ?? 0); ?>"><?php echo s((string) ($group['name'] ?? 'Zona')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="rounded-2xl bg-white border border-slate-200 px-4 py-4">
                            <p class="text-sm font-semibold text-slate-800">Modalidad base</p>
                            <p class="text-sm text-slate-500 mt-1"><?php echo $defaultService ? s((string) ($defaultService['name'] ?? 'Reserva general')) : 'Reserva general'; ?></p>
                        </div>
                    </div>
                <?php elseif (empty($services)): ?>
                    <p class="text-slate-500">No hay servicios disponibles en este momento.</p>
                <?php else: ?>
                    <h2 class="text-xl font-bold text-slate-900 mb-4"><?php echo $isRestaurantProfile ? 'Elige experiencia o turno' : '¿Qué necesitas?'; ?></h2>
                    <div class="grid grid-cols-1 gap-3">
                        <?php foreach ($services as $srv): ?>
                            <button @click="selectService(<?php echo htmlspecialchars(json_encode($srv)); ?>)" 
                                    :class="selectedService && selectedService.id == <?php echo $srv['id']; ?> ? 'border-indigo-600 ring-1 ring-indigo-600 bg-indigo-50/50' : 'border-slate-200 hover:border-indigo-300'"
                                    class="w-full text-left p-4 rounded-2xl border transition-all duration-200 group flex justify-between items-center">
                                <div>
                                    <h3 class="font-bold text-slate-900 group-hover:text-indigo-600 transition-colors"><?php echo s($srv['name']); ?></h3>
                                    <?php if ($srv['description']): ?>
                            <p class="text-sm text-slate-500 mt-1 line-clamp-2"><?php echo s($srv['description']); ?></p>
                                    <?php endif; ?>
                                    <div class="flex items-center gap-3 mt-3">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 text-slate-600 text-xs font-semibold">
                                            <i class="fa-regular fa-clock"></i> <?php echo (int)$srv['duration_minutes']; ?> min
                                        </span>
                                        <?php if ($srv['price'] > 0): ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-100">
                                                <?php echo number_format($srv['price'], 2); ?> €
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-slate-100 text-slate-600 text-xs font-bold border border-slate-200">
                                                Gratis
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="w-6 h-6 rounded-full border-2 flex items-center justify-center transition-colors" 
                                     :class="selectedService && selectedService.id == <?php echo $srv['id']; ?> ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-slate-300 text-transparent'">
                                    <i class="fa-solid fa-check text-xs"></i>
                                </div>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- STEP 2: DATE & TIME -->
            <div x-show="step === 2" style="display:none;" x-transition.opacity.duration.300ms>
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-xl font-bold text-slate-900"><?php echo $isRestaurantProfile ? 'Elige día, hora y comensales' : 'Elige fecha y hora'; ?></h2>
                    <span class="text-xs font-bold text-indigo-600 bg-indigo-50 px-3 py-1.5 rounded-lg" x-text="selectedService ? selectedService.name : '<?php echo $isRestaurantProfile ? 'Reserva de mesa' : ''; ?>'"></span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <!-- Calendar Picker (Native Date Input for simplicity, styled) -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-2">Día</label>
                        <input type="hidden" x-model="selectedDate">
                        <div class="relative">
                            <button type="button" x-ref="dateTrigger" class="w-full bg-white border border-slate-200 text-slate-900 text-lg p-4 rounded-xl shadow-sm focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 outline-none transition-all cursor-pointer flex items-center justify-between gap-3" @click="toggleDatePicker()">
                                <span class="font-semibold" x-text="formattedSelectedDate()"></span>
                                <span class="label-mono text-[10px] text-secondary uppercase">Calendario</span>
                            </button>
                            <div x-show="datePickerOpen" x-transition.opacity.duration.150ms @click.away="closeDatePicker()" :style="datePopoverStyle" class="fixed z-[220] rounded-2xl border border-slate-200 bg-white p-4 shadow-2xl">
                                <div class="flex items-center justify-between gap-2">
                                    <button type="button" class="h-9 w-9 rounded-full border border-secondary/15 text-primary" @click="prevMonth()">&#8249;</button>
                                    <div class="font-semibold text-primary capitalize" x-text="monthLabel()"></div>
                                    <button type="button" class="h-9 w-9 rounded-full border border-secondary/15 text-primary" @click="nextMonth()">&#8250;</button>
                                </div>
                                <div class="mt-3 grid grid-cols-7 gap-1 text-center">
                                    <template x-for="weekday in dateWeekdays" :key="weekday">
                                        <div class="label-mono text-[9px] text-secondary py-1" x-text="weekday"></div>
                                    </template>
                                    <template x-for="day in calendarDays()" :key="day.key">
                                        <button type="button" class="h-10 rounded-xl text-sm transition-colors" :class="day.value === selectedDate ? 'bg-indigo-600 text-white font-semibold' : (day.inMonth ? 'bg-slate-50 text-slate-900 hover:bg-slate-100' : 'text-slate-400 hover:bg-slate-50')" @click="selectDate(day.value)">
                                            <span :class="isToday(day.value) && day.value !== selectedDate ? 'inline-flex h-7 w-7 items-center justify-center rounded-full border border-indigo-300 text-indigo-600' : ''" x-text="day.day"></span>
                                        </button>
                                    </template>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 text-xs font-semibold" @click="setQuickDate(1)">Mañana</button>
                                    <button type="button" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 text-xs font-semibold" @click="setQuickDate(7)">+7 días</button>
                                    <button type="button" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 text-xs font-semibold" @click="setQuickDate(14)">+14 días</button>
                                </div>
                            </div>
                        </div>
                        <p class="text-xs text-slate-500 mt-3"><i class="fa-solid fa-info-circle mr-1"></i> Selecciona un día laborable para ver las horas disponibles.</p>
                    </div>

                    <!-- Time Slots -->
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-2">Horas disponibles</label>
                        
                        <div x-show="isLoadingSlots" class="py-8 text-center text-slate-400">
                            <i class="fa-solid fa-circle-notch fa-spin text-2xl mb-2"></i>
                            <p class="text-sm font-medium">Buscando huecos...</p>
                        </div>

                        <div x-show="!isLoadingSlots && selectedDate === ''" class="py-8 text-center text-slate-400 border-2 border-dashed border-slate-200 rounded-xl">
                            <i class="fa-regular fa-calendar-days text-2xl mb-2"></i>
                            <p class="text-sm font-medium">Selecciona un día primero</p>
                        </div>

                        <div x-show="!isLoadingSlots && selectedDate !== '' && availableSlots.length === 0" class="py-8 text-center text-amber-600 bg-amber-50 rounded-xl border border-amber-100">
                            <i class="fa-solid fa-calendar-xmark text-2xl mb-2"></i>
                            <p class="text-sm font-bold">No hay horas disponibles</p>
                            <p class="text-xs mt-1">Prueba seleccionando otro día de la semana.</p>
                        </div>

                        <div x-show="!isLoadingSlots && availableSlots.length > 0" class="grid grid-cols-3 gap-3 max-h-64 overflow-y-auto pr-2 custom-scrollbar">
                            <template x-for="slot in availableSlots" :key="slot">
                                <button @click="selectedTime = slot" 
                                        :class="selectedTime === slot ? 'bg-indigo-600 text-white border-indigo-600 shadow-md' : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-300 hover:bg-slate-50'"
                                        class="py-3 px-2 rounded-xl border text-sm font-bold transition-all">
                                    <span x-text="slot"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <?php if (!empty($activeCapabilities['party_size'])): ?>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-bold text-slate-700 mb-2">Número de comensales</label>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <template x-for="size in partySizeOptions" :key="size">
                                    <button
                                        @click="partySize = size; if (selectedDate) fetchSlots()"
                                        type="button"
                                        :class="partySize === size ? 'bg-indigo-600 text-white border-indigo-600 shadow-md' : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-300 hover:bg-slate-50'"
                                        class="py-3 px-2 rounded-xl border text-sm font-bold transition-all"
                                    >
                                        <span x-text="size + (size === 1 ? ' persona' : ' personas')"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($isRestaurantProfile && !empty($resourceGroups)): ?>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-bold text-slate-700 mb-2">Zona preferida</label>
                            <select x-model.number="preferredGroupId" @change="if (selectedDate) fetchSlots()" data-core-select data-core-select-search="false" data-core-select-placeholder="Zona preferida" class="w-full rounded-md border border-slate-200 bg-white px-3 py-3 text-sm font-medium text-slate-700">
                                <option value="0">Cualquier zona</option>
                                <?php foreach ($resourceGroups as $group): ?>
                                    <option value="<?php echo (int) ($group['id'] ?? 0); ?>"><?php echo s((string) ($group['name'] ?? 'Zona')); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- STEP 3: DETAILS -->
            <div x-show="step === 3" style="display:none;" x-transition.opacity.duration.300ms>
                <div class="bg-indigo-50 border border-indigo-100 rounded-2xl p-5 mb-8 flex items-start gap-4">
                    <div class="w-12 h-12 bg-white rounded-full flex items-center justify-center text-indigo-600 shrink-0 shadow-sm">
                        <i class="fa-regular fa-clock text-xl"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-indigo-600 uppercase tracking-widest mb-1"><?php echo $isRestaurantProfile ? 'Resumen de tu reserva' : 'Resumen de tu cita'; ?></p>
                        <p class="text-slate-900 font-bold text-lg leading-tight" x-text="selectedService ? selectedService.name : '<?php echo $isRestaurantProfile ? 'Reserva de mesa' : ''; ?>'"></p>
                        <p class="text-slate-600 text-sm mt-1">
                            El día <strong x-text="formatDate(selectedDate)" class="text-slate-900"></strong> a las <strong x-text="selectedTime" class="text-slate-900"></strong>
                            <?php if (!empty($activeCapabilities['party_size'])): ?>
                                para <strong x-text="partySize" class="text-slate-900"></strong> <span x-text="partySize === 1 ? 'comensal' : 'comensales'"></span>
                            <?php endif; ?>
                        </p>
                        <?php if ($isRestaurantProfile && !empty($resourceGroups)): ?>
                            <p class="text-slate-500 text-sm mt-1" x-show="preferredGroupId > 0">
                                Zona preferida:
                                <strong class="text-slate-900" x-text="(resourceGroups.find(group => Number(group.id || 0) === preferredGroupId) || {}).name || 'Cualquier zona'"></strong>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <h2 class="text-xl font-bold text-slate-900 mb-6 border-b border-slate-100 pb-2"><?php echo $isRestaurantProfile ? 'Datos de la reserva' : 'Tus datos de contacto'; ?></h2>
                <form @submit.prevent="submitBooking" class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1">Nombre completo *</label>
                        <input type="text" x-model="formData.name" required class="w-full bg-slate-50 px-4 py-3 rounded-xl border border-slate-200 focus:border-indigo-500 focus:bg-white outline-none transition-all">
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-slate-700 mb-1">Email *</label>
                        <input type="email" x-model="formData.email" required class="w-full bg-slate-50 px-4 py-3 rounded-xl border border-slate-200 focus:border-indigo-500 focus:bg-white outline-none transition-all">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-bold text-slate-700 mb-1">Teléfono</label>
                        <input type="tel" x-model="formData.phone" class="w-full bg-slate-50 px-4 py-3 rounded-xl border border-slate-200 focus:border-indigo-500 focus:bg-white outline-none transition-all">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-bold text-slate-700 mb-1"><?php echo $isRestaurantProfile ? 'Notas para la reserva' : 'Notas o comentarios adicionales'; ?></label>
                        <textarea x-model="formData.notes" rows="3" class="w-full bg-slate-50 px-4 py-3 rounded-xl border border-slate-200 focus:border-indigo-500 focus:bg-white outline-none transition-all resize-none"></textarea>
                    </div>
                </form>
            </div>

            <!-- SUCCESS STATE -->
            <div x-show="step === 4" style="display:none;" x-transition.opacity.duration.500ms class="text-center py-10">
                <div class="w-24 h-24 bg-emerald-100 text-emerald-500 rounded-full flex items-center justify-center mx-auto mb-6">
                    <i class="fa-solid fa-check text-4xl"></i>
                </div>
                <h2 class="text-3xl font-bold text-slate-900 mb-4">¡Reserva confirmada!</h2>
                <p class="text-slate-600 text-lg max-w-md mx-auto">
                    <?php if ($isRestaurantProfile): ?>
                        Hemos registrado tu mesa correctamente. Te esperamos el día <strong x-text="formatDate(selectedDate)"></strong> a las <strong x-text="selectedTime"></strong>.
                    <?php else: ?>
                        Te hemos reservado el hueco correctamente. Te esperamos el día <strong x-text="formatDate(selectedDate)"></strong> a las <strong x-text="selectedTime"></strong>.
                    <?php endif; ?>
                </p>
                <button @click="window.location.reload()" class="mt-8 px-6 py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl font-bold transition-colors">Volver al inicio</button>
            </div>

        </div>

        <!-- Navigation Footer -->
        <div x-show="step < 4" class="bg-slate-50 border-t border-slate-100 p-4 md:p-6 flex justify-between items-center mt-auto">
            <button @click="prevStep()" :disabled="step === 1" class="px-6 py-3 rounded-xl font-bold text-slate-600 hover:bg-slate-200 transition-colors disabled:opacity-30 disabled:cursor-not-allowed">
                Atrás
            </button>
            <button @click="nextStep()" :disabled="(step===1 && bookingProfileConfig.restaurant_use_experience_selector && !selectedService) || (step===2 && (!selectedDate || !selectedTime)) || isSubmitting" 
                    class="px-8 py-3 rounded-xl font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-md shadow-indigo-600/20 transition-all disabled:opacity-50 disabled:shadow-none flex items-center gap-2">
                <span x-text="step === 3 ? (isSubmitting ? 'Procesando...' : 'Confirmar Reserva') : 'Siguiente'">Siguiente</span>
                <i x-show="step < 3" class="fa-solid fa-arrow-right"></i>
            </button>
        </div>

    </div>

    <!-- Footer link -->
    <p class="mt-8 text-xs font-bold text-slate-400 uppercase tracking-widest"><?php echo s($publicFooter); ?></p>

    <script>
        const bookingProfileConfig = <?php echo json_encode([
            'profile' => $profileCode,
            'supports_party_size' => !empty($activeCapabilities['party_size']),
            'ui_mode' => (string) ($uiConfig['mode'] ?? 'generic'),
            'restaurant_use_experience_selector' => $restaurantUseExperienceSelector,
            'default_service' => $defaultService,
            'resource_groups' => $resourceGroups,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

        function bookingApp() {
            return {
                step: 1,
                errorMsg: '',
                selectedService: bookingProfileConfig.default_service || null,
                selectedDate: '',
                selectedTime: '',
                datePickerOpen: false,
                dateCursor: null,
                datePopoverStyle: '',
                partySize: 2,
                preferredGroupId: 0,
                partySizeOptions: [1, 2, 3, 4, 5, 6, 7, 8],
                resourceGroups: bookingProfileConfig.resource_groups || [],
                dateWeekdays: ['L', 'M', 'X', 'J', 'V', 'S', 'D'],
                minDate: new Date().toISOString().split('T')[0],
                availableSlots: [],
                isLoadingSlots: false,
                isSubmitting: false,
                formData: {
                    name: '',
                    email: '',
                    phone: '',
                    notes: ''
                },

                init() {
                    this.dateCursor = this.selectedDate ? new Date(this.selectedDate + 'T00:00:00') : new Date();
                    if (bookingProfileConfig.profile === 'restaurant' && !bookingProfileConfig.restaurant_use_experience_selector && bookingProfileConfig.default_service) {
                        this.selectedService = bookingProfileConfig.default_service;
                    }
                    const syncPosition = () => {
                        if (this.datePickerOpen) this.syncDatePopoverPosition();
                    };
                    window.addEventListener('resize', syncPosition);
                    window.addEventListener('scroll', syncPosition, true);
                },

                selectService(srv) {
                    this.selectedService = srv;
                    this.errorMsg = '';
                    // Auto advance
                    setTimeout(() => { this.step = 2; }, 150);
                },

                prevStep() {
                    if (this.step > 1) {
                        this.step--;
                        this.errorMsg = '';
                    }
                },

                nextStep() {
                    if (this.step === 1 && bookingProfileConfig.restaurant_use_experience_selector && !this.selectedService) return;
                    if (this.step === 1 && !bookingProfileConfig.restaurant_use_experience_selector && !this.selectedService) {
                        this.errorMsg = 'No hay una modalidad base disponible para esta reserva.';
                        return;
                    }
                    if (this.step === 2 && (!this.selectedDate || !this.selectedTime || (bookingProfileConfig.supports_party_size && this.partySize < 1))) {
                        this.errorMsg = 'Debes seleccionar una fecha y una hora.';
                        return;
                    }
                    this.errorMsg = '';
                    
                    if (this.step === 3) {
                        this.submitBooking();
                    } else {
                        this.step++;
                    }
                },

                toggleDatePicker() {
                    this.datePickerOpen = !this.datePickerOpen;
                    if (this.datePickerOpen) {
                        this.$nextTick(() => this.syncDatePopoverPosition());
                    }
                },

                closeDatePicker() {
                    this.datePickerOpen = false;
                },

                syncDatePopoverPosition() {
                    const trigger = this.$refs.dateTrigger;
                    if (!trigger) return;
                    const rect = trigger.getBoundingClientRect();
                    const viewportWidth = window.innerWidth || document.documentElement.clientWidth || 1280;
                    const desiredWidth = Math.max(rect.width, 320);
                    const width = Math.min(desiredWidth, Math.max(280, viewportWidth - 24));
                    const left = Math.max(12, Math.min(rect.left, viewportWidth - width - 12));
                    const top = rect.bottom + 8;
                    this.datePopoverStyle = `left:${Math.round(left)}px;top:${Math.round(top)}px;width:${Math.round(width)}px;z-index:80;`;
                },

                async fetchSlots() {
                    if (!this.selectedDate || !this.selectedService) return;
                    
                    this.selectedTime = '';
                    this.isLoadingSlots = true;
                    this.availableSlots = [];
                    this.errorMsg = '';

                    try {
                        const response = await fetch(`<?php echo app_path('actions/booking/public_get_slots.php'); ?>?date=${this.selectedDate}&service_id=${this.selectedService.id}&party_size=${this.partySize}&group_id=${this.preferredGroupId}`);
                        const data = await response.json();
                        
                        if (data.error) {
                            this.errorMsg = data.error;
                        } else {
                            this.availableSlots = data.slots || [];
                        }
                    } catch (e) {
                        this.errorMsg = 'Error de conexión al cargar los horarios.';
                    } finally {
                        this.isLoadingSlots = false;
                    }
                },

                async submitBooking() {
                    // Validar form HTML5 manualmente para Alpine
                    if (!this.formData.name || !this.formData.email) {
                        this.errorMsg = 'Por favor, rellena tu nombre y email.';
                        return;
                    }
                    
                    this.isSubmitting = true;
                    this.errorMsg = '';

                    const payload = {
                        service_id: this.selectedService ? this.selectedService.id : 0,
                        date: this.selectedDate,
                        time: this.selectedTime,
                        party_size: bookingProfileConfig.supports_party_size ? this.partySize : 1,
                        preferred_group_id: this.preferredGroupId,
                        ...this.formData
                    };

                    try {
                        const response = await fetch('<?php echo app_path('actions/booking/public_book.php'); ?>', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });
                        const data = await response.json();
                        
                        if (!data.success) {
                            this.errorMsg = data.error || 'Error al procesar la reserva.';
                            this.isSubmitting = false;
                        } else {
                            this.step = 4; // Éxito
                        }
                    } catch (e) {
                        this.errorMsg = 'Error de conexión. Inténtalo de nuevo.';
                        this.isSubmitting = false;
                    }
                },

                formatDate(dateStr) {
                    if (!dateStr) return '';
                    const d = new Date(dateStr);
                    return d.toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
                },

                formattedSelectedDate() {
                    if (!this.selectedDate) return 'Selecciona una fecha';
                    const d = new Date(this.selectedDate + 'T00:00:00');
                    return d.toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' });
                },

                monthLabel() {
                    const cursor = this.dateCursor instanceof Date ? this.dateCursor : new Date();
                    return cursor.toLocaleDateString('es-ES', { month: 'long', year: 'numeric' });
                },

                prevMonth() {
                    const cursor = this.dateCursor instanceof Date ? new Date(this.dateCursor) : new Date();
                    cursor.setMonth(cursor.getMonth() - 1);
                    this.dateCursor = cursor;
                },

                nextMonth() {
                    const cursor = this.dateCursor instanceof Date ? new Date(this.dateCursor) : new Date();
                    cursor.setMonth(cursor.getMonth() + 1);
                    this.dateCursor = cursor;
                },

                calendarDays() {
                    const cursor = this.dateCursor instanceof Date ? new Date(this.dateCursor) : new Date();
                    const start = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
                    const startWeekday = (start.getDay() + 6) % 7;
                    start.setDate(start.getDate() - startWeekday);
                    const days = [];
                    for (let i = 0; i < 42; i++) {
                        const day = new Date(start);
                        day.setDate(start.getDate() + i);
                        const iso = day.toISOString().split('T')[0];
                        days.push({
                            key: iso + '-' + i,
                            value: iso,
                            day: day.getDate(),
                            inMonth: day.getMonth() === cursor.getMonth()
                        });
                    }
                    return days;
                },

                isToday(dateValue) {
                    if (!dateValue) return false;
                    const today = new Date().toISOString().split('T')[0];
                    return dateValue === today;
                },

                selectDate(dateValue) {
                    if (!dateValue || dateValue < this.minDate) return;
                    this.selectedDate = dateValue;
                    this.dateCursor = new Date(dateValue + 'T00:00:00');
                    this.closeDatePicker();
                    this.fetchSlots();
                },

                setQuickDate(daysAhead) {
                    const base = new Date();
                    base.setDate(base.getDate() + Number(daysAhead || 0));
                    const iso = base.toISOString().split('T')[0];
                    this.selectDate(iso);
                }
            }
        }
    </script>
</body>
</html>
