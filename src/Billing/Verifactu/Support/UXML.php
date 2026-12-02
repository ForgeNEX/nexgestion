<?php

namespace App\Billing\Verifactu\Support;

use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use InvalidArgumentException;

class UXML
{
    private DOMDocument $document;
    private DOMElement $element;

    /** @var array<string,string> */
    private array $namespaces;

    /**
     * @param array<string,string> $namespaces
     */
    private function __construct(DOMDocument $document, DOMElement $element, array $namespaces = [])
    {
        $this->document = $document;
        $this->element = $element;
        $this->namespaces = $namespaces !== [] ? $namespaces : self::extractNamespaces($document->documentElement);
    }

    /**
     * @param array<string,string> $attributes
     */
    public static function newInstance(string $qualifiedName, ?string $value = null, array $attributes = []): self
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = false;

        $namespaces = [];
        foreach ($attributes as $name => $attrValue) {
            if ($name === 'xmlns') {
                $namespaces[''] = (string) $attrValue;
            } elseif (str_starts_with($name, 'xmlns:')) {
                $namespaces[substr($name, 6)] = (string) $attrValue;
            }
        }

        $root = self::createElement($document, $qualifiedName, $namespaces);
        foreach ($attributes as $name => $attrValue) {
            if ($name === 'xmlns') {
                $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns', (string) $attrValue);
                continue;
            }
            if (str_starts_with($name, 'xmlns:')) {
                $root->setAttributeNS('http://www.w3.org/2000/xmlns/', $name, (string) $attrValue);
                continue;
            }
            $root->setAttribute($name, (string) $attrValue);
        }
        if ($value !== null) {
            $root->appendChild($document->createTextNode($value));
        }

        $document->appendChild($root);
        return new self($document, $root, $namespaces);
    }

    public static function fromString(string $xml): self
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->preserveWhiteSpace = false;
        $document->formatOutput = false;
        $loaded = @$document->loadXML($xml, LIBXML_NONET);
        if (!$loaded || !$document->documentElement instanceof DOMElement) {
            throw new InvalidArgumentException('Invalid XML payload.');
        }
        return new self($document, $document->documentElement, self::extractNamespaces($document->documentElement));
    }

    public function element(): DOMElement
    {
        return $this->element;
    }

    public function asText(): string
    {
        return trim($this->element->textContent);
    }

    public function asXML(): string
    {
        $xml = $this->document->saveXML();
        if ($xml === false) {
            throw new InvalidArgumentException('Unable to serialize XML.');
        }
        return $xml;
    }

    public function add(string $qualifiedName, ?string $value = null): self
    {
        $child = self::createElement($this->document, $qualifiedName, $this->namespaces);
        if ($value !== null) {
            $child->appendChild($this->document->createTextNode($value));
        }
        $this->element->appendChild($child);
        return new self($this->document, $child, $this->namespaces);
    }

    public function get(string $path): ?self
    {
        $nodes = $this->query($path);
        if ($nodes->length <= 0) {
            return null;
        }
        $node = $nodes->item(0);
        return $node instanceof DOMElement ? new self($this->document, $node, $this->namespaces) : null;
    }

    /**
     * @return self[]
     */
    public function getAll(string $path): array
    {
        $nodes = $this->query($path);
        $result = [];
        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $result[] = new self($this->document, $node, $this->namespaces);
            }
        }
        return $result;
    }

    private function query(string $path): DOMNodeList
    {
        $dynamicNamespaces = [];
        $normalizedPath = preg_replace_callback(
            '/\{([^}]+)\}([A-Za-z0-9_-]+)/',
            static function (array $matches) use (&$dynamicNamespaces): string {
                $uri = $matches[1];
                if (!isset($dynamicNamespaces[$uri])) {
                    $dynamicNamespaces[$uri] = 'ns' . (count($dynamicNamespaces) + 1);
                }
                return $dynamicNamespaces[$uri] . ':' . $matches[2];
            },
            $path
        );

        if (!is_string($normalizedPath) || $normalizedPath === '') {
            throw new InvalidArgumentException('Invalid XPath expression.');
        }

        $xpath = new DOMXPath($this->document);
        foreach ($this->namespaces as $prefix => $uri) {
            if ($prefix !== '' && $uri !== '') {
                $xpath->registerNamespace($prefix, $uri);
            }
        }
        foreach ($dynamicNamespaces as $uri => $prefix) {
            $xpath->registerNamespace($prefix, $uri);
        }

        $nodes = $xpath->query($normalizedPath, $this->element);
        if (!$nodes instanceof DOMNodeList) {
            throw new InvalidArgumentException('XPath query failed.');
        }
        return $nodes;
    }

    /**
     * @param array<string,string> $namespaces
     */
    private static function createElement(DOMDocument $document, string $qualifiedName, array $namespaces): DOMElement
    {
        $parts = explode(':', $qualifiedName, 2);
        if (count($parts) === 2 && isset($namespaces[$parts[0]]) && $namespaces[$parts[0]] !== '') {
            return $document->createElementNS($namespaces[$parts[0]], $qualifiedName);
        }
        if (count($parts) === 1 && isset($namespaces['']) && $namespaces[''] !== '') {
            return $document->createElementNS($namespaces[''], $qualifiedName);
        }
        return $document->createElement($qualifiedName);
    }

    /**
     * @return array<string,string>
     */
    private static function extractNamespaces(?DOMElement $element): array
    {
        $namespaces = [];
        if (!$element instanceof DOMElement) {
            return $namespaces;
        }

        foreach ($element->attributes as $attribute) {
            if ($attribute->nodeName === 'xmlns') {
                $namespaces[''] = $attribute->nodeValue ?? '';
                continue;
            }
            if (str_starts_with($attribute->nodeName, 'xmlns:')) {
                $namespaces[substr($attribute->nodeName, 6)] = $attribute->nodeValue ?? '';
            }
        }

        if ($element->prefix !== null && $element->namespaceURI !== null) {
            $namespaces[$element->prefix] = $element->namespaceURI;
        }

        return $namespaces;
    }
}
