<?php

declare(strict_types=1);

namespace OCA\FlzPermissionMatrix\PublicApi\V1;

use InvalidArgumentException;

final class PermissionProviderResult {
    /**
     * @param list<PermissionRule> $rules
     * @param list<string> $warnings
     * @param array<string, mixed>|null $groupPermissionModel Additiv V1-kompatibel: serialisiertes
     *        gruppenbezogenes Berechtigungsmodell (own/group/foreign je Objekttyp) im
     *        flz_shared-Vertrag `flz_shared/group-permission-model` (toArray()-Form).
     */
    public function __construct(
        private array $rules,
        private bool $complete = true,
        private array $warnings = [],
        private ?array $groupPermissionModel = null,
    ) {
        foreach ($rules as $rule) {
            if (!$rule instanceof PermissionRule) {
                throw new InvalidArgumentException('Ungültige Berechtigungsanbieter-Regel.');
            }
        }
        if ($groupPermissionModel !== null && !self::isValidModelShape($groupPermissionModel)) {
            throw new InvalidArgumentException('Ungültiges gruppenbezogenes Berechtigungsmodell.');
        }
        $this->rules = array_values($rules);
        $this->warnings = array_values(array_unique(array_map('strval', $warnings)));
        $this->groupPermissionModel = $groupPermissionModel;
    }

    /** @return list<PermissionRule> */
    public function rules(): array { return $this->rules; }
    public function complete(): bool { return $this->complete; }
    /** @return list<string> */
    public function warnings(): array { return $this->warnings; }
    /** @return array<string, mixed>|null */
    public function groupPermissionModel(): ?array { return $this->groupPermissionModel; }

    /** Minimale Formprüfung des Modell-Arrays; die semantische Prüfung (Scope/Operationen) bleibt fail-closed im Adapter. */
    private static function isValidModelShape(array $model): bool {
        return ($model['contract'] ?? null) === 'flz_shared/group-permission-model'
            && is_string($model['contract_version'] ?? null)
            && is_string($model['app_id'] ?? null)
            && is_array($model['lines'] ?? null);
    }
}
