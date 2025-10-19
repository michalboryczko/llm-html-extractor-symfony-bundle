<?php

namespace LlmHtmlExtractor\SymfonyBundle\Model;

class LlmExtractionJsonSchema
{
    private string $type = 'object';

    /** @var array<string, LlmExtractionJsonSchemaProperty> */
    private array $properties = [];

    public function addProperty(LlmExtractionJsonSchemaProperty $property): void
    {
        $this->properties[$property->name] = $property;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $schema = [
            'type' => $this->type,
            'properties' => [],
        ];
        foreach ($this->properties as $property) {
            $schema['properties'][$property->name] = [
                'type' => $property->type,
                'description' => $property->description,
            ];
        }

        return $schema;
    }
}
