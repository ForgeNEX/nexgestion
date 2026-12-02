<?php

declare(strict_types=1);

final class SignaturesCoreFakeMediaLibrary
{
    public function __construct(private readonly string $path)
    {
    }

    /** @return array{mode:string,path:string} */
    public function resolveRead(string $relativePath, int $ttl): array
    {
        return ['mode' => 'path', 'path' => $this->path];
    }

    /** @return array{ok:bool} */
    public function upload(array $file, array $options = []): array
    {
        return ['ok' => false];
    }
}

$root = dirname(__DIR__);
$pdfPath = tempnam(sys_get_temp_dir(), 'signatures_pdf_');
if (!is_string($pdfPath) || $pdfPath === '') {
    throw new RuntimeException('No se pudo crear PDF temporal.');
}
file_put_contents($pdfPath, "%PDF-1.4\n% simulated signature document\n");
$fakeMedia = new SignaturesCoreFakeMediaLibrary($pdfPath);
function app_media(): SignaturesCoreFakeMediaLibrary
{
    global $fakeMedia;
    return $fakeMedia;
}

require_once $root . '/modules/firmas_digitales/lib/simulated_provider.php';
require_once $root . '/modules/firmas_digitales/lib/signature_service.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec((string) file_get_contents($root . '/modules/firmas_digitales/db/install.sqlite.sql'));
$pdo->exec('CREATE TABLE core_media (id INTEGER PRIMARY KEY, original_name TEXT NOT NULL, mime_type TEXT NOT NULL, size INTEGER NOT NULL, path TEXT NOT NULL)');
$pdo->exec("INSERT INTO core_media (id, original_name, mime_type, size, path) VALUES (1, 'contrato.pdf', 'application/pdf', " . filesize($pdfPath) . ", 'uploads/media/2026/08/contrato.pdf')");

$service = new FirmasDigitalesSignatureService($pdo, $root);
$input = [
    'source_type' => 'contracts',
    'source_id' => '42',
    'document_media_id' => 1,
    'profile' => 'simple',
    'signers' => [
        ['name' => 'Ana Test', 'email' => 'ana@example.test', 'auth_method' => 'email_link'],
    ],
    'authentication_policy' => ['email_link' => true],
    'metadata' => ['test' => true],
];

$first = $service->createEnvelope($input, 'create-key-1', 9);
$second = $service->createEnvelope($input, 'create-key-1', 9);
if (($first['envelope']['public_id'] ?? null) !== ($second['envelope']['public_id'] ?? null)) {
    throw new RuntimeException('La idempotencia de createEnvelope no devolvió el mismo envelope.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM mod_signatures_envelopes')->fetchColumn() !== 1) {
    throw new RuntimeException('createEnvelope duplicó el envelope.');
}

$envelopeId = (int) ($first['envelope']['id'] ?? 0);
$started = $service->startSigning($envelopeId, 'start-key-1', 9);
$startedAgain = $service->startSigning($envelopeId, 'start-key-1', 9);
if (($started['envelope']['state'] ?? null) !== 'pending') {
    throw new RuntimeException('startSigning no dejó el envelope pending.');
}
if (($started['envelope']['provider_key'] ?? null) !== 'simulated'
    || ($startedAgain['envelope']['provider_operation_id'] ?? null) !== ($started['envelope']['provider_operation_id'] ?? null)) {
    throw new RuntimeException('El proveedor simulado no es idempotente.');
}

$completed = $service->simulateProviderCompletion($envelopeId, 9);
if (($completed['envelope']['state'] ?? null) !== 'signed') {
    throw new RuntimeException('El callback simulado no completó la firma.');
}

$validation = $service->validateSignature($envelopeId);
if (($validation['status'] ?? null) !== 'indeterminate') {
    throw new RuntimeException('La validación simulada no debe declararse criptográficamente válida.');
}
if (($validation['technical_checks'][1]['status'] ?? null) !== 'passed') {
    throw new RuntimeException('El hash del documento no coincide con el snapshot.');
}

$evidence = $service->getEvidencePackage($envelopeId, 9);
$evidenceAgain = $service->getEvidencePackage($envelopeId, 9);
if (($evidence['package_sha256'] ?? '') === '' || ($evidence['id'] ?? null) !== ($evidenceAgain['id'] ?? null)) {
    throw new RuntimeException('El paquete de evidencias no es reproducible.');
}

$secondEnvelope = $service->createEnvelope(array_replace($input, ['source_id' => '43']), 'create-key-2', 9);
$service->cancelEnvelope((int) $secondEnvelope['envelope']['id'], 'Prueba de cancelación', 9);
$cancelled = $service->getStatus((int) $secondEnvelope['envelope']['id']);
if (($cancelled['envelope']['state'] ?? null) !== 'cancelled') {
    throw new RuntimeException('cancelEnvelope no dejó el estado cancelled.');
}
if (($cancelled['signers'][0]['state'] ?? null) !== 'cancelled') {
    throw new RuntimeException('cancelEnvelope no actualizó el estado del firmante.');
}

@unlink($pdfPath);
echo "signatures_core_service_contract_test: OK\n";
