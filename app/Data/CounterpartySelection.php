<?php

namespace App\Data;

/**
 * 明細行の「取引先の radio 選択状態」を表す値オブジェクト。
 *
 * form の 4 フィールドから作られ、以下を意味づける:
 *   - どのボタンが checked か (UI 描画用)
 *   - Registrar に渡す registerAttrs のキー/値 (登録用)
 *   - 学習済み exact 一致がある行での pre-check / fallback
 *
 * radio の排他制御は Livewire 側で行うため、通常はどれか 1 つだけが truthy。
 * ただし priority を明確に定義しておくと、state drift 時にも安全に決着する。
 */
final class CounterpartySelection
{
    public function __construct(
        public readonly ?int $counterpartyId = null,
        public readonly string $candidate = '',
        public readonly string $freeName = '',
        public readonly bool $none = false,
    ) {}

    /**
     * @param  array{counterparty_id?: ?int, counterparty_candidate?: ?string, counterparty_name?: ?string, counterparty_none?: ?bool}  $form
     */
    public static function fromForm(array $form): self
    {
        return new self(
            counterpartyId: $form['counterparty_id'] ?? null,
            candidate: (string) ($form['counterparty_candidate'] ?? ''),
            freeName: (string) ($form['counterparty_name'] ?? ''),
            none: (bool) ($form['counterparty_none'] ?? false),
        );
    }

    /**
     * どのフィールドにも値がない = ユーザーが radio に触れていない状態。
     * このときだけ「学習 exact suggestion」を pre-check / fallback 採用する。
     */
    public function isEmpty(): bool
    {
        return $this->counterpartyId === null
            && trim($this->candidate) === ''
            && trim($this->freeName) === ''
            && $this->none === false;
    }

    /**
     * Registrar に渡す registerAttrs のキー/値を返す。
     *
     * 優先度:
     *   1. none = true          → 空 (CP なしで登録)
     *   2. counterparty_id      → counterparty_id
     *   3. counterparty_name    → counterparty_name (自由入力)
     *   4. counterparty_candidate → counterparty_name (parse 候補)
     *   5. 全部空 + exact fallback → counterparty_id (学習済み exact のフォールバック)
     *
     * radio が真に排他されていれば 1〜4 のどれか 1 つしか該当しない。
     *
     * @return array{counterparty_id?: int, counterparty_name?: string}
     */
    public function toRegisterAttrs(?int $exactSuggestionCounterpartyId = null): array
    {
        if ($this->none) {
            return [];
        }

        if ($this->counterpartyId !== null) {
            return ['counterparty_id' => $this->counterpartyId];
        }

        $freeTrimmed = trim($this->freeName);
        if ($freeTrimmed !== '') {
            return ['counterparty_name' => $freeTrimmed];
        }

        $candidateTrimmed = trim($this->candidate);
        if ($candidateTrimmed !== '') {
            return ['counterparty_name' => $candidateTrimmed];
        }

        if ($exactSuggestionCounterpartyId !== null) {
            return ['counterparty_id' => $exactSuggestionCounterpartyId];
        }

        return [];
    }

    /**
     * 「既存 CP i」ボタンが radio checked か。
     * 明示的に選ばれている場合、または未選択かつ exact suggestion CP と一致する場合に true。
     */
    public function existingCounterpartyChecked(int $counterpartyId, ?int $exactSuggestionCounterpartyId = null): bool
    {
        if ($this->counterpartyId === $counterpartyId) {
            return true;
        }

        if ($this->isEmpty() && $exactSuggestionCounterpartyId === $counterpartyId) {
            return true;
        }

        return false;
    }

    /**
     * 「parse 候補 X」ボタンが radio checked か。
     */
    public function parseCandidateChecked(string $candidate): bool
    {
        $trimmed = trim($candidate);

        return $trimmed !== '' && trim($this->candidate) === $trimmed;
    }

    /**
     * 「指定しない」ボタンが radio checked か。
     */
    public function noneChecked(): bool
    {
        return $this->none;
    }
}
