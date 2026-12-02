class StaffMember {
  const StaffMember({required this.id, required this.name, this.email = ''});

  final int id;
  final String name;
  final String email;

  factory StaffMember.fromJson(Map<String, dynamic> json) => StaffMember(
    id: int.tryParse('${json['id'] ?? ''}') ?? 0,
    name: '${json['name'] ?? 'Usuario'}'.trim(),
    email: '${json['email'] ?? ''}'.trim(),
  );
}
