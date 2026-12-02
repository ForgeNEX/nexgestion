class UiText {
  const UiText._();

  static const _technicalFields = <String>{
    'schema_snapshot',
    'schema',
    'response_data',
    'answers',
    'values',
    'data',
    'messages',
    'submitter_profile',
    'assigned_user_id',
    'client_id',
    'prospect_id',
    'form_id',
    'user_id',
    'step_id',
    'automation_last_escalation_key',
  };

  static const _labels = <String, String>{
    'submitted_at': 'Recibida',
    'source_label': 'Origen',
    'relation_status': 'Vinculación',
    'assigned_to': 'Asignado a',
    'owner_name': 'Responsable',
    'followup_status': 'Seguimiento',
    'status': 'Estado',
    'priority': 'Prioridad',
    'start_at': 'Inicio',
    'end_at': 'Fin',
    'starts_at': 'Inicio',
    'ends_at': 'Fin',
    'due_at': 'Vencimiento',
    'scheduled_for': 'Programado para',
    'created_at': 'Creado',
    'updated_at': 'Actualizado',
    'step_id': 'Etapa',
    'step_name': 'Etapa',
    'task_kind': 'Tipo de tarea',
    'reminder_policy': 'Política de recordatorios',
    'automation_last_escalation_key': 'Última automatización',
    'client_name': 'Cliente',
    'prospect_name': 'Contacto',
    'client_type': 'Tipo de cliente',
    'prospect_type': 'Tipo de contacto',
    'ticket_number': 'Número de ticket',
    'task_type': 'Tipo de tarea',
    'payment_status': 'Estado del cobro',
    'supply_status': 'Estado de suministro',
    'verifactu_status': 'Estado fiscal',
    'document_type': 'Tipo de documento',
    'marketing_consent_status': 'Consentimiento comercial',
    'assigned_user_name': 'Responsable',
    'id': 'Identificador',
    'name': 'Nombre',
    'title': 'Título',
    'subject': 'Asunto',
    'description': 'Descripción',
    'content': 'Contenido',
    'email': 'Correo',
    'phone': 'Teléfono',
    'mobile': 'Móvil',
    'address': 'Dirección',
    'city': 'Ciudad',
    'province': 'Provincia',
    'country': 'País',
    'postal_code': 'Código postal',
    'quantity': 'Cantidad',
    'total': 'Total',
  };

  static bool isTechnicalField(String key) =>
      _technicalFields.contains(key.trim().toLowerCase());

  static String fieldLabel(String key) {
    final normalized = key.trim().toLowerCase();
    return _labels[normalized] ?? _humanize(normalized);
  }

  static String labelFor(String key, String? configuredLabel) {
    final normalized = key.trim().toLowerCase();
    if (_labels.containsKey(normalized)) return _labels[normalized]!;
    final configured = configuredLabel?.trim() ?? '';
    return configured.isNotEmpty ? configured : fieldLabel(key);
  }

  static String value(String key, dynamic raw) {
    if (raw == null) return '';
    if (raw is bool) return raw ? 'Sí' : 'No';
    final value = '$raw'.trim();
    if (value.isEmpty) return '';

    final normalizedKey = key.trim().toLowerCase();
    if (_isDateKey(normalizedKey)) return dateTime(value);
    if (normalizedKey == 'status' || normalizedKey == 'followup_status') {
      return status(value);
    }
    if (normalizedKey == 'priority') return priority(value);
    if (normalizedKey == 'relation_status') return relationStatus(value);
    if (normalizedKey == 'task_kind') return taskKind(value);
    if (normalizedKey == 'reminder_policy') return reminderPolicy(value);
    if (normalizedKey == 'lifecycle_stage') return lifecycleStage(value);
    if (normalizedKey == 'payment_status') return paymentStatus(value);
    if (normalizedKey == 'supply_status') return supplyStatus(value);
    if (normalizedKey == 'verifactu_status') return fiscalStatus(value);
    if (normalizedKey == 'client_type' || normalizedKey == 'prospect_type') {
      return contactType(value);
    }
    return value;
  }

  static String status(String value) => switch (value.trim().toLowerCase()) {
    'received' || 'open' || 'new' => 'Recibido',
    'assigned' => 'Asignado',
    'in_progress' || 'in progress' => 'En proceso',
    'pending' || 'en_espera' || 'waiting_staff' || 'pending_staff' =>
      'Pendiente de atención',
    'waiting_customer' || 'pending_customer' => 'Pendiente del cliente',
    'resolved' => 'Resuelto',
    'closed' => 'Cerrado',
    'draft' => 'Borrador',
    'sent' => 'Enviado',
    'accepted' => 'Aceptado',
    'rejected' => 'Rechazado',
    'cancelled' => 'Cancelado',
    'converted' => 'Convertido',
    'delivered' => 'Entregado',
    'failed' => 'Con incidencias',
    'queued' => 'En cola',
    'sending' => 'Enviando',
    'pending_sync' || 'pendiente_sincronizacion' =>
      'Pendiente de sincronización',
    _ => _humanizeKnownValue(value),
  };

  static String priority(String value) => switch (value.trim().toLowerCase()) {
    'urgent' => 'Urgente',
    'high' || 'alta' => 'Alta',
    'medium' || 'media' || 'normal' => 'Normal',
    'low' || 'baja' => 'Baja',
    _ => _humanizeKnownValue(value),
  };

  static String relationStatus(String value) =>
      switch (value.trim().toLowerCase()) {
        'matched_client' => 'Vinculada a un cliente',
        'matched_prospect' => 'Vinculada a un contacto',
        'unmatched' || 'none' => 'Sin vinculación',
        _ => _humanizeKnownValue(value),
      };

  static String taskKind(String value) => switch (value.trim().toLowerCase()) {
    'standard' => 'Estándar',
    'custom' => 'Personalizada',
    'template' => 'Plantilla',
    _ => _humanizeKnownValue(value),
  };

  static String reminderPolicy(String value) =>
      switch (value.trim().toLowerCase()) {
        'inherit' => 'Heredada',
        'default' => 'Predeterminada',
        'none' || 'disabled' => 'Desactivada',
        _ => _humanizeKnownValue(value),
      };

  static String paymentStatus(String value) =>
      switch (value.trim().toLowerCase()) {
        'pending' => 'Pendiente',
        'paid' => 'Pagado',
        'partial' || 'partially_paid' => 'Pago parcial',
        'refunded' => 'Devuelto',
        _ => _humanizeKnownValue(value),
      };

  static String supplyStatus(String value) =>
      switch (value.trim().toLowerCase()) {
        'stock' || 'in_stock' => 'En stock',
        'waiting_parts' || 'pending' => 'Pendiente de piezas',
        'ordered' => 'Pedido',
        'received' => 'Recibida',
        'unavailable' => 'No disponible',
        _ => _humanizeKnownValue(value),
      };

  static String fiscalStatus(String value) =>
      switch (value.trim().toLowerCase()) {
        'draft' => 'Pendiente',
        'ready' => 'Preparado',
        'queued' || 'sending' => 'Enviando',
        'accepted' || 'accepted_with_warnings' => 'Aceptada',
        'rejected' || 'failed' => 'Requiere revisión',
        _ => _humanizeKnownValue(value),
      };

  static String contactType(String value) => switch (value.trim().toLowerCase()) {
    'individual' || 'person' => 'Persona',
    'company' || 'business' => 'Empresa',
    'lead' => 'Contacto potencial',
    _ => _humanizeKnownValue(value),
  };

  static String lifecycleStage(String value) =>
      switch (value.trim().toLowerCase()) {
        'lead' => 'Contacto potencial',
        'prospect' => 'Prospecto',
        'customer' || 'client' => 'Cliente',
        'inactive' => 'Inactivo',
        _ => _humanizeKnownValue(value),
      };

  static String dateTime(dynamic raw) {
    final value = '$raw'.trim();
    final date = DateTime.tryParse(value);
    if (date == null) return value;
    String two(int number) => number.toString().padLeft(2, '0');
    return '${two(date.day)}/${two(date.month)}/${date.year} · '
        '${two(date.hour)}:${two(date.minute)}';
  }

  static bool _isDateKey(String key) =>
      key.endsWith('_at') || key.endsWith('_date') || key == 'date';

  static String _humanize(String value) {
    if (value.isEmpty) return '';
    final words = value.replaceAll('_', ' ').split(RegExp(r'\s+'));
    return words
        .where((word) => word.isNotEmpty)
        .map((word) => '${word[0].toUpperCase()}${word.substring(1).toLowerCase()}')
        .join(' ');
  }

  static String _humanizeKnownValue(String value) => _humanize(value);
}
