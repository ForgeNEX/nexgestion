<?php
declare(strict_types=1);

namespace App\Application\Service;

final class ClientViewService
{
    public static function buildFollowups(array $interactions, int $limit = 8): array
    {
        $followups = array_values(array_filter($interactions, static function (array $row): bool {
            return trim((string) ($row['next_step_at'] ?? '')) !== '';
        }));

        usort($followups, static function (array $a, array $b): int {
            $ats = strtotime((string) ($a['next_step_at'] ?? ''));
            $bts = strtotime((string) ($b['next_step_at'] ?? ''));
            return ($ats ?: PHP_INT_MAX) <=> ($bts ?: PHP_INT_MAX);
        });

        return array_slice($followups, 0, max(1, $limit));
    }

    public static function filterCampaignsForClient(array $campaigns, string $province, string $city, int $limit = 30): array
    {
        $clientProvince = mb_strtolower(trim($province), 'UTF-8');
        $clientCity = mb_strtolower(trim($city), 'UTF-8');
        $matched = [];

        foreach ($campaigns as $campaign) {
            $rawFilters = (string) ($campaign['filters'] ?? '');
            $decodedFilters = [];
            if ($rawFilters !== '') {
                $decoded = json_decode($rawFilters, true);
                if (is_array($decoded)) {
                    $decodedFilters = $decoded;
                }
            }

            $filterProvince = mb_strtolower(trim((string) ($decodedFilters['province'] ?? '')), 'UTF-8');
            $filterCity = mb_strtolower(trim((string) ($decodedFilters['city'] ?? '')), 'UTF-8');
            $matchesProvince = ($filterProvince === '' || ($clientProvince !== '' && $clientProvince === $filterProvince));
            $matchesCity = ($filterCity === '' || ($clientCity !== '' && $clientCity === $filterCity));
            if (!$matchesProvince || !$matchesCity) {
                continue;
            }
            $matched[] = $campaign;
        }

        return array_slice($matched, 0, max(1, $limit));
    }

    public static function findNextOpenTaskDueAt(array $tasks): string
    {
        $nextDueTs = false;
        $nextDueAt = '';
        foreach ($tasks as $task) {
            $status = strtolower((string) ($task['status'] ?? ''));
            if (in_array($status, ['completada', 'realizada'], true)) {
                continue;
            }
            $dueAt = trim((string) ($task['due_at'] ?? ''));
            if ($dueAt === '') {
                continue;
            }
            $dueTs = strtotime($dueAt);
            if ($dueTs === false) {
                continue;
            }
            if ($nextDueTs === false || $dueTs < $nextDueTs) {
                $nextDueTs = $dueTs;
                $nextDueAt = $dueAt;
            }
        }
        return $nextDueAt;
    }

    public static function buildRepresentativeMaps(array $repRows): array
    {
        $ids = [];
        $names = [];
        $profiles = [];
        foreach ($repRows as $repRow) {
            $companyId = (int) ($repRow['company_client_id'] ?? 0);
            $repId = (int) ($repRow['representative_id'] ?? 0);
            $repName = (string) ($repRow['representative_name'] ?? '');
            if ($companyId <= 0 || $repId <= 0 || $repName === '') {
                continue;
            }
            $ids[$companyId][] = $repId;
            $names[$companyId][] = $repName;
            $profiles[$repId] = [
                'id' => $repId,
                'name' => $repName,
                'client_type' => (string) ($repRow['representative_client_type'] ?? 'persona'),
                'dni' => (string) ($repRow['representative_dni'] ?? ''),
                'email' => (string) ($repRow['representative_email'] ?? ''),
                'phone' => (string) ($repRow['representative_phone'] ?? ''),
                'address' => (string) ($repRow['representative_address'] ?? ''),
                'zip_code' => (string) ($repRow['representative_zip_code'] ?? ''),
                'city' => (string) ($repRow['representative_city'] ?? ''),
                'province' => (string) ($repRow['representative_province'] ?? ''),
                'created_at' => (string) ($repRow['representative_created_at'] ?? ''),
            ];
        }
        return ['ids' => $ids, 'names' => $names, 'profiles' => $profiles];
    }

    public static function buildPortalAccountsMap(array $portalRows): array
    {
        $map = [];
        foreach ($portalRows as $portalRow) {
            $clientId = (int) ($portalRow['client_id'] ?? 0);
            if ($clientId <= 0) {
                continue;
            }
            $map[$clientId] = [
                'login_email' => strtolower(trim((string) ($portalRow['login_email'] ?? ''))),
                'is_active' => (int) ($portalRow['is_active'] ?? 0) === 1,
                'last_login_at' => trim((string) ($portalRow['last_login_at'] ?? '')),
            ];
        }
        return $map;
    }

    public static function buildTagMap(array $tagRows): array
    {
        $map = [];
        foreach ($tagRows as $tagRow) {
            $clientId = (int) ($tagRow['client_id'] ?? 0);
            $tagId = (int) ($tagRow['tag_id'] ?? 0);
            $tagName = (string) ($tagRow['tag_name'] ?? '');
            $tagColor = (string) ($tagRow['tag_color'] ?? '#3B82F6');
            if ($clientId <= 0 || $tagId <= 0 || $tagName === '') {
                continue;
            }
            $map[$clientId][] = ['id' => $tagId, 'name' => $tagName, 'color' => $tagColor];
            $assignmentId = (int) ($tagRow['assignment_id'] ?? 0);
            if ($assignmentId > 0) {
                $map[$clientId][count($map[$clientId]) - 1]['assignment_id'] = $assignmentId;
            }
        }
        return $map;
    }

    public static function buildLastInteractionMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $clientId = (int) ($row['client_id'] ?? 0);
            if ($clientId <= 0) {
                continue;
            }
            $map[$clientId] = (string) ($row['last_interaction_at'] ?? '');
        }
        return $map;
    }

    public static function buildTaskAlertMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $clientId = (int) ($row['client_id'] ?? 0);
            if ($clientId <= 0) {
                continue;
            }
            $map[$clientId] = [
                'open_tasks' => (int) ($row['open_tasks'] ?? 0),
                'next_due_at' => (string) ($row['next_due_at'] ?? ''),
            ];
        }
        return $map;
    }

    public static function buildHealthMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $row) {
            $clientId = (int) ($row['client_id'] ?? 0);
            if ($clientId <= 0) {
                continue;
            }
            $map[$clientId] = (int) ($row['score'] ?? 0);
        }
        return $map;
    }

    public static function buildAddressSuggestionData(array $addressRows): array
    {
        $suggestions = [];
        $autofill = [];

        foreach ($addressRows as $addressRow) {
            $address = trim((string) ($addressRow['address'] ?? ''));
            if ($address === '') {
                continue;
            }
            $city = trim((string) ($addressRow['city'] ?? ''));
            $province = trim((string) ($addressRow['province'] ?? ''));
            $zip = trim((string) ($addressRow['zip_code'] ?? ''));

            $parts = [$address];
            if ($city !== '') { $parts[] = $city; }
            if ($province !== '') { $parts[] = $province; }
            if ($zip !== '') { $parts[] = $zip; }

            $suggestions[] = ['address' => $address, 'display' => implode(', ', $parts)];

            $key = mb_strtolower($address, 'UTF-8');
            if (!isset($autofill[$key])) {
                $autofill[$key] = ['zip_code' => $zip, 'city' => $city, 'province' => $province];
            }
        }

        $seen = [];
        $suggestions = array_values(array_filter($suggestions, static function (array $entry) use (&$seen): bool {
            $key = mb_strtolower((string) ($entry['address'] ?? ''), 'UTF-8');
            if ($key === '' || isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;
            return true;
        }));

        return ['suggestions' => $suggestions, 'autofill' => $autofill];
    }
}
