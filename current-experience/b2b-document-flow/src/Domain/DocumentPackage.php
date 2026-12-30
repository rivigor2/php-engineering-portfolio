<?php

declare(strict_types=1);

namespace Portfolio\DocumentFlow\Domain;

use InvalidArgumentException;

final readonly class DocumentPackage
{
    /** @var non-empty-list<array{entity_id: string, type: string, direction: string, status: string, fields?: array<string, mixed>}> */
    public array $entities;

    /** @param array<array-key, mixed> $entities Raw list decoded from the incoming JSON. */
    public function __construct(
        public string $packageId,
        public string $organizationId,
        array $entities,
    ) {
        if (trim($packageId) === '' || trim($organizationId) === '' || $entities === [] || !array_is_list($entities)) {
            throw new InvalidArgumentException('Package, organization and a non-empty entity list are required.');
        }

        $this->entities = array_map(self::parseEntity(...), $entities);
    }

    /** @return array{entity_id: string, type: string, direction: string, status: string, fields?: array<string, mixed>} */
    private static function parseEntity(mixed $raw): array
    {
        if (!is_array($raw)) {
            throw new InvalidArgumentException('Entity must be an object.');
        }

        $entity = [
            'entity_id' => self::requiredString($raw['entity_id'] ?? null),
            'type' => self::requiredString($raw['type'] ?? null),
            'direction' => self::requiredString($raw['direction'] ?? null),
            'status' => self::requiredString($raw['status'] ?? null),
        ];

        if (array_key_exists('fields', $raw)) {
            if (!is_array($raw['fields'])) {
                throw new InvalidArgumentException('Document fields must be an object.');
            }
            $fields = [];
            foreach ($raw['fields'] as $name => $value) {
                if (!is_string($name) || trim($name) === '') {
                    throw new InvalidArgumentException('Document fields must have names.');
                }
                $fields[$name] = $value;
            }
            $entity['fields'] = $fields;
        }

        // Dropping unknown input silently could make different deliveries look identical.
        if (array_diff_key($raw, $entity) !== []) {
            throw new InvalidArgumentException('Unexpected entity attribute.');
        }

        return $entity;
    }

    private static function requiredString(mixed $value): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('Entity identity, type, direction and status are required.');
        }

        return $value;
    }
}
