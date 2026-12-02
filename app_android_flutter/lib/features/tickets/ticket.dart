class Ticket {
  const Ticket({
    required this.id,
    required this.title,
    required this.status,
    required this.priority,
    this.clientName,
  });
  final int id;
  final String title;
  final String status;
  final String priority;
  final String? clientName;
  String get statusLabel => ticketStatusLabel(status);
  String get priorityLabel => ticketPriorityLabel(priority);
  factory Ticket.fromJson(Map<String, dynamic> json) => Ticket(
    id: int.tryParse('${json['id'] ?? ''}') ?? 0,
    title: '${json['title'] ?? 'Ticket sin asunto'}',
    status: '${json['status'] ?? ''}',
    priority: '${json['priority'] ?? ''}',
    clientName: json['client_name']?.toString(),
  );
}

String ticketStatusLabel(String value) => switch (value.trim().toLowerCase()) {
  'received' || 'open' || 'new' => 'Recibido',
  'assigned' => 'Asignado',
  'in_progress' || 'in progress' => 'En proceso',
  'waiting_customer' || 'pending_customer' => 'Pendiente del cliente',
  'waiting_staff' ||
  'pending_staff' ||
  'pending' ||
  'en_espera' => 'Pendiente de atención',
  'resolved' => 'Resuelto',
  'closed' => 'Cerrado',
  _ => value.trim().isEmpty ? 'Sin estado' : _humanize(value),
};

String ticketPriorityLabel(String value) =>
    switch (value.trim().toLowerCase()) {
      'urgent' => 'Urgente',
      'high' => 'Alta',
      'medium' || 'normal' => 'Normal',
      'low' => 'Baja',
      _ => value.trim().isEmpty ? 'Normal' : _humanize(value),
    };

String _humanize(String value) {
  final words = value.trim().replaceAll('_', ' ').split(RegExp(r'\s+'));
  return words
      .where((word) => word.isNotEmpty)
      .map(
        (word) => '${word[0].toUpperCase()}${word.substring(1).toLowerCase()}',
      )
      .join(' ');
}
