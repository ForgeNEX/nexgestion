<?php
declare(strict_types=1);

/**
 * Renders the rich-text payload stored in a ticket message.
 *
 * Ticket messages originate from the CoreRichEditor or plain-text clients. This
 * is the single server-side trust boundary for both staff and portal surfaces.
 */
function tickets_render_message_html(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }

    if (!str_contains($raw, '<')) {
        return nl2br(htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    $allowedTags = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'code', 'pre', 'blockquote', 'cite',
        'ul', 'ol', 'li', 'label', 'span', 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'figure', 'img', 'figcaption', 'input',
    ];
    $allowedAttributes = [
        'a' => ['href', 'target', 'rel'],
        'ul' => ['class'],
        'img' => ['src', 'alt'],
        'input' => ['type', 'disabled', 'checked'],
    ];

    try {
        $document = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="utf-8" ?><div id="ticket-message-root">' . $raw . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $root = $document->getElementById('ticket-message-root');
        if (!$root instanceof DOMElement) {
            return nl2br(htmlspecialchars(strip_tags($raw), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        $sanitizeNode = static function (DOMNode $node) use (&$sanitizeNode, $allowedTags, $allowedAttributes): void {
            if ($node instanceof DOMElement) {
                $tagName = strtolower($node->tagName);

                for ($child = $node->firstChild; $child !== null;) {
                    $nextChild = $child->nextSibling;
                    $sanitizeNode($child);
                    $child = $nextChild;
                }

                if (!in_array($tagName, $allowedTags, true)) {
                    $parent = $node->parentNode;
                    if ($parent !== null) {
                        while ($node->firstChild !== null) {
                            $parent->insertBefore($node->firstChild, $node);
                        }
                        $parent->removeChild($node);
                    }
                    return;
                }

                $permittedAttributes = $allowedAttributes[$tagName] ?? [];
                for ($index = $node->attributes->length - 1; $index >= 0; $index--) {
                    $attribute = $node->attributes->item($index);
                    if ($attribute === null) {
                        continue;
                    }
                    $attributeName = strtolower($attribute->nodeName);
                    if (!in_array($attributeName, $permittedAttributes, true)) {
                        $node->removeAttributeNode($attribute);
                    }
                }

                if ($tagName === 'a') {
                    $href = trim((string) $node->getAttribute('href'));
                    if ($href === '' || !preg_match('~^(?:https?://|mailto:|tel:|/|#)~i', $href)) {
                        $node->removeAttribute('href');
                    }
                    if (strtolower((string) $node->getAttribute('target')) === '_blank') {
                        $node->setAttribute('rel', 'noopener noreferrer');
                    } else {
                        $node->removeAttribute('target');
                        $node->removeAttribute('rel');
                    }
                }

                if ($tagName === 'ul' && $node->getAttribute('class') !== 'ce-checklist-readonly') {
                    $node->removeAttribute('class');
                }

                if ($tagName === 'img') {
                    $src = trim((string) $node->getAttribute('src'));
                    if ($src === '' || !preg_match('#^(?:https?://|/)#i', $src)) {
                        $node->parentNode?->removeChild($node);
                    }
                }

                if ($tagName === 'input') {
                    if (strtolower((string) $node->getAttribute('type')) !== 'checkbox') {
                        $node->parentNode?->removeChild($node);
                        return;
                    }
                    $node->setAttribute('disabled', 'disabled');
                }
            }
        };

        for ($child = $root->firstChild; $child !== null;) {
            $nextChild = $child->nextSibling;
            $sanitizeNode($child);
            $child = $nextChild;
        }

        $html = '';
        foreach ($root->childNodes as $childNode) {
            $html .= $document->saveHTML($childNode);
        }

        return trim($html);
    } catch (Throwable) {
        return nl2br(htmlspecialchars(strip_tags($raw), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
}

/**
 * Produces the safe plain-text representation for non-HTML ticket consumers.
 */
function tickets_render_message_text(string $raw): string
{
    $html = tickets_render_message_html($raw);
    if ($html === '') {
        return '';
    }

    try {
        $document = new DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="utf-8" ?><div id="ticket-message-text-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $root = $document->getElementById('ticket-message-text-root');
        if (!$root instanceof DOMElement) {
            return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $blockTags = ['p', 'br', 'li', 'blockquote', 'pre', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'figure', 'figcaption'];
        $readNode = static function (DOMNode $node) use (&$readNode, $blockTags): string {
            if ($node instanceof DOMText) {
                return $node->nodeValue;
            }

            $text = '';
            for ($child = $node->firstChild; $child !== null; $child = $child->nextSibling) {
                $text .= $readNode($child);
            }

            if ($node instanceof DOMElement && in_array(strtolower($node->tagName), $blockTags, true)) {
                $text .= "\n";
            }

            return $text;
        };

        $text = $readNode($root);
        $text = preg_replace('/[ \t]+\n/u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        return trim($text);
    } catch (Throwable) {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
