import 'package:flutter/gestures.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

/// Renders contact details and links as actions while keeping ordinary text plain.
class ActionableText extends StatefulWidget {
  const ActionableText(
    this.text, {
    super.key,
    this.style,
    this.textAlign,
    this.maxLines,
  });

  final String text;
  final TextStyle? style;
  final TextAlign? textAlign;
  final int? maxLines;

  @override
  State<ActionableText> createState() => _ActionableTextState();
}

class _ActionableTextState extends State<ActionableText> {
  final List<TapGestureRecognizer> _recognizers = [];

  @override
  void dispose() {
    _disposeRecognizers();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    _disposeRecognizers();
    final style = widget.style ?? DefaultTextStyle.of(context).style;
    final linkStyle = style.copyWith(
      color: Theme.of(context).colorScheme.primary,
      decoration: TextDecoration.underline,
      decorationColor: Theme.of(context).colorScheme.primary,
    );
    return Text.rich(
      TextSpan(children: _spans(widget.text, style, linkStyle)),
      textAlign: widget.textAlign,
      maxLines: widget.maxLines,
      overflow: widget.maxLines == null
          ? TextOverflow.visible
          : TextOverflow.ellipsis,
    );
  }

  List<InlineSpan> _spans(String text, TextStyle style, TextStyle linkStyle) {
    final spans = <InlineSpan>[];
    var cursor = 0;
    for (final match in _linkPattern.allMatches(text)) {
      if (match.start > cursor) {
        spans.add(
          TextSpan(text: text.substring(cursor, match.start), style: style),
        );
      }
      final token = _trimTrailingPunctuation(match.group(0) ?? '');
      final trailing = (match.group(0) ?? '').substring(token.length);
      final uri = _uriFor(token);
      if (uri == null) {
        spans.add(TextSpan(text: token, style: style));
      } else {
        final recognizer = TapGestureRecognizer()..onTap = () => _launch(uri);
        _recognizers.add(recognizer);
        spans.add(
          TextSpan(text: token, style: linkStyle, recognizer: recognizer),
        );
      }
      if (trailing.isNotEmpty)
        spans.add(TextSpan(text: trailing, style: style));
      cursor = match.end;
    }
    if (cursor < text.length)
      spans.add(TextSpan(text: text.substring(cursor), style: style));
    return spans;
  }

  Future<void> _launch(Uri uri) =>
      launchUrl(uri, mode: LaunchMode.externalApplication);

  void _disposeRecognizers() {
    for (final recognizer in _recognizers) {
      recognizer.dispose();
    }
    _recognizers.clear();
  }
}

final RegExp _linkPattern = RegExp(
  r'(?:(?:https?://|www\.)[^\s<>]+|[\w.+-]+@[\w-]+(?:\.[\w-]+)+|\+?\d[\d\s().-]{6,}\d)',
  caseSensitive: false,
);
final RegExp _emailPattern = RegExp(r'^[\w.+-]+@[\w-]+(?:\.[\w-]+)+$');
final RegExp _datePattern = RegExp(r'^\d{4}-\d{2}-\d{2}(?:\s|T)');

String _trimTrailingPunctuation(String value) =>
    value.replaceFirst(RegExp(r'[.,;:!?]+$'), '');

Uri? _uriFor(String value) {
  if (value.isEmpty || _datePattern.hasMatch(value)) return null;
  if (_emailPattern.hasMatch(value)) return Uri(scheme: 'mailto', path: value);
  if (value.startsWith(RegExp(r'https?://', caseSensitive: false))) {
    return Uri.tryParse(value);
  }
  if (value.startsWith(RegExp(r'www\.', caseSensitive: false))) {
    return Uri.tryParse('https://$value');
  }
  final digits = value.replaceAll(RegExp(r'\D'), '');
  if (digits.length >= 7) {
    final normalized = value.replaceAll(RegExp(r'[^+\d]'), '');
    return Uri(scheme: 'tel', path: normalized);
  }
  return null;
}
