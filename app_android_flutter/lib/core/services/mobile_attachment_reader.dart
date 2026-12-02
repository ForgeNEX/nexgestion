import 'dart:io';

class MobileAttachmentTooLargeException implements Exception {
  const MobileAttachmentTooLargeException(this.actualBytes);

  final int actualBytes;

  @override
  String toString() =>
      'El archivo supera el límite de ${MobileAttachmentReader.maxMegabytes} MB.';
}

class MobileAttachmentReader {
  const MobileAttachmentReader._();

  static const int maxMegabytes = 8;
  static const int maxBytes = maxMegabytes * 1024 * 1024;

  static void validateSize(int size) {
    if (size > maxBytes) throw MobileAttachmentTooLargeException(size);
  }

  static Future<List<int>> readPath(String path) async {
    final file = File(path);
    validateSize(await file.length());
    final bytes = await file.readAsBytes();
    validateSize(bytes.length);
    return bytes;
  }
}
