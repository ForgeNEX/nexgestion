import 'package:flutter_test/flutter_test.dart';
import 'package:forgenex_mobile/core/services/mobile_attachment_reader.dart';

void main() {
  test('accepts attachments up to the API limit', () {
    expect(
      () => MobileAttachmentReader.validateSize(
        MobileAttachmentReader.maxBytes,
      ),
      returnsNormally,
    );
  });

  test('rejects attachments before reading when they exceed 8 MB', () {
    expect(
      () => MobileAttachmentReader.validateSize(
        MobileAttachmentReader.maxBytes + 1,
      ),
      throwsA(
        isA<MobileAttachmentTooLargeException>().having(
          (error) => error.toString(),
          'message',
          contains('8 MB'),
        ),
      ),
    );
  });
}
