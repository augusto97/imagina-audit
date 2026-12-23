<?php
/**
 * Checks del snapshot sobre usuarios. El plugin solo entrega conteos por rol,
 * no los nombres, para no filtrar datos sensibles.
 */

class WpSnapshotUsersChecker extends WpSnapshotChecker {
    public function analyzeRoleCounts(): ?array {
        $users = $this->section('users');
        $roles = [];
        $admins = null;
        foreach ((array) ($users['roles'] ?? []) as $role) {
            $count = (int) ($role['user_count'] ?? 0);
            if (($role['slug'] ?? '') === 'administrator') $admins = $count;
            if ($count > 0) $roles[] = ['slug' => $role['slug'] ?? '', 'name' => $role['name'] ?? $role['slug'] ?? '', 'userCount' => $count, 'capCount' => (int) ($role['cap_count'] ?? 0)];
        }
        // Sin el conteo de administradores no hay nada que evaluar.
        if (!$admins) return null;
        usort($roles, fn($a, $b) => $b['userCount'] <=> $a['userCount']);

        $total = (int) ($users['total_users'] ?? 0);
        $score = $admins <= 3 ? 100 : ($admins <= 8 ? 75 : 62);
        return $this->metric('users_roles', 'users', $total, $score === 100 ? 'ok' : 'many', $score, ['total' => $total, 'admins' => $admins], ['total' => $total, 'administrators' => $admins, 'rolesBreakdown' => $roles]);
    }

    public function analyzeAppPasswords(): ?array {
        $check = $this->securityCheck('app_passwords');
        if ($check === null) return null;
        $enabled = (bool) ($check['value'] ?? false);
        return $this->metric('app_passwords', 'apppw', $enabled, $enabled ? 'enabled' : 'disabled', null, [], ['enabled' => $enabled]);
    }
}
