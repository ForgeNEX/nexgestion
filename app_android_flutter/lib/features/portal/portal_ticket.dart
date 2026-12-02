class PortalTicket {
  const PortalTicket({
    required this.id,
    required this.title,
    required this.status,
    required this.priority,
    required this.updatedAt,
  });

  final int id;
  final String title;
  final String status;
  final String priority;
  final String updatedAt;

  factory PortalTicket.fromJson(Map<String, dynamic> json) => PortalTicket(
    id: int.tryParse('${json['id'] ?? ''}') ?? 0,
    title: '${json['title'] ?? 'Ticket sin asunto'}',
    status: '${json['status'] ?? 'open'}',
    priority: '${json['priority'] ?? 'normal'}',
    updatedAt: '${json['updated_at'] ?? ''}',
  );
}
