<?php

declare(strict_types=1);

namespace App\Shared\Chatbot\LaravelAi;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Deserializer;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use LogicException;

/**
 * One of ATIERAbot's function definitions, given to Laravel AI so its Groq driver can offer it to the model.
 *
 * Laravel AI only describes the tool to Groq here: ChatbotAssistant still runs every call itself, after its own RBAC
 * and argument checks, so handle() is never used.
 */
final class ChatbotTool implements Tool
{
    /** @param  array{name: string, description?: string, parameters?: array<string, mixed>}  $function */
    public function __construct(private readonly array $function) {}

    /**
     * @param  array<int, array<string, mixed>>  $definitions  OpenAI-style [{type: function, function: {...}}]
     * @return list<\App\Shared\Chatbot\LaravelAi\ChatbotTool>
     */
    public static function fromDefinitions(array $definitions): array
    {
        $tools = [];
        foreach ($definitions as $definition) {
            if (is_array($definition['function'] ?? null) && is_string($definition['function']['name'] ?? null)) {
                $tools[] = new self($definition['function']);
            }
        }

        return $tools;
    }

    public function name(): string
    {
        return $this->function['name'];
    }

    public function description(): string
    {
        return (string) ($this->function['description'] ?? '');
    }

    /** The definition's JSON schema as Laravel JsonSchema types (property by property, with required ones marked). */
    public function schema(JsonSchema $schema): array
    {
        $parameters = $this->function['parameters'] ?? [];
        $required = is_array($parameters['required'] ?? null) ? $parameters['required'] : [];
        $types = [];
        foreach (is_array($parameters['properties'] ?? null) ? $parameters['properties'] : [] as $name => $property) {
            $type = Deserializer::deserialize(is_array($property) ? $property : []);
            $types[$name] = in_array($name, $required, true) ? $type->required() : $type;
        }

        return $types;
    }

    public function handle(Request $request): string
    {
        throw new LogicException('ATIERAbot runs its tools itself (ChatbotAssistant), after its own permission checks.');
    }
}
