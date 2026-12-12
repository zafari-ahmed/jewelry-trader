<?php

namespace App\Support;

use Stringable;

/**
 * A customer's postal address, in one shape.
 *
 * It is stored as JSON on the customer, which is flexible and therefore easy
 * to disagree with: the checkout wrote four keys, the admin screens read none
 * of them, and the customer's own account page could not edit what it had
 * typed. Each surface knew a different amount about the same record.
 *
 * Everything that reads or writes an address goes through here, so the keys,
 * the validation and the way it reads on a page are decided once.
 */
class PostalAddress implements Stringable
{
    /** @var list<string> */
    public const FIELDS = ['street', 'city', 'state', 'postal_code'];

    private function __construct(
        public readonly string $street,
        public readonly string $city,
        public readonly string $state,
        public readonly string $postalCode,
    ) {}

    /** @param array<string, mixed>|null $address */
    public static function fromArray(?array $address): self
    {
        $address ??= [];

        return new self(
            trim((string) ($address['street'] ?? '')),
            trim((string) ($address['city'] ?? '')),
            strtoupper(trim((string) ($address['state'] ?? ''))),
            trim((string) ($address['postal_code'] ?? '')),
        );
    }

    /**
     * Only the four keys, so a stray form field never lands in the record.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function only(array $input): array
    {
        return self::fromArray(array_intersect_key($input, array_flip(self::FIELDS)))->toArray();
    }

    /**
     * Validation rules for a form holding an address under `$prefix`.
     *
     * Optional by default: plenty of customers are walk-ins with no address
     * on file, and a shop should still be able to record their name.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(string $prefix, bool $required = false): array
    {
        $first = $required ? 'required' : 'nullable';

        return [
            "{$prefix}.street" => [$first, 'string', 'max:255'],
            "{$prefix}.city" => [$first, 'string', 'max:120'],
            // Two letters: the tax rate for a web order is chosen by state,
            // so a free-text "California" would quietly miss the table.
            "{$prefix}.state" => [$first, 'string', 'size:2'],
            "{$prefix}.postal_code" => [$first, 'string', 'max:16'],
        ];
    }

    /** @return array<string, string> */
    public static function names(string $prefix): array
    {
        return [
            "{$prefix}.street" => 'street',
            "{$prefix}.city" => 'city',
            "{$prefix}.state" => 'state',
            "{$prefix}.postal_code" => 'postcode',
        ];
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'street' => $this->street,
            'city' => $this->city,
            'state' => $this->state,
            'postal_code' => $this->postalCode,
        ];
    }

    public function isEmpty(): bool
    {
        return $this->street === '' && $this->city === '' && $this->state === '' && $this->postalCode === '';
    }

    /**
     * The address as it belongs on an envelope: street, then the town line.
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $town = trim(implode(' ', array_filter([
            $this->city === '' ? '' : rtrim($this->city, ','),
            $this->state,
            $this->postalCode,
        ])));

        // The comma only earns its place when a town follows the street.
        if ($this->city !== '' && $this->state !== '') {
            $town = $this->city.', '.trim($this->state.' '.$this->postalCode);
        }

        return array_values(array_filter([$this->street, $town]));
    }

    public function singleLine(): string
    {
        return implode(', ', $this->lines());
    }

    public function __toString(): string
    {
        return $this->singleLine();
    }
}
