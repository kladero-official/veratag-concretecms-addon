<?php

declare(strict_types=1);

namespace VeraTag\Concrete\Contract;

final class JsonDecoder
{
    /** @return array<string, mixed> */
    public function decodeObject(string $body): array
    {
        try {
            $decoded = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new ApiError('veratag_invalid_json', 'Invalid JSON request body.', 400, $error);
        }
        if (!$decoded instanceof \stdClass) {
            throw new ApiError('veratag_invalid_json', 'A JSON object is required.', 400);
        }
        return $this->objectToArray($decoded);
    }

    /** This boundary converts decoded native JSON values into validated plain arrays. */
    private function objectToArray(\stdClass $object): array
    {
        $result = [];
        foreach (get_object_vars($object) as $key => $value) {
            $result[$key] = $this->normalizeValue($value);
        }
        return $result;
    }

    /** The JSON parser yields untyped native values at this one boundary. */
    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $members = $this->objectToArray($value);
            return $members === [] ? new \stdClass() : $members;
        }
        if (is_array($value)) {
            return array_map($this->normalizeValue(...), $value);
        }
        if (is_scalar($value) || $value === null) {
            return $value;
        }
        throw new ApiError('veratag_invalid_json', 'Unsupported JSON value.', 400);
    }
}
