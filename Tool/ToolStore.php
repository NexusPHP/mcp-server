<?php

declare(strict_types=1);

/**
 * This file is part of the Nexus MCP SDK package.
 *
 * (c) 2026 John Paul E. Balandan, CPA <paulbalandan@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Nexus\Mcp\Server\Tool;

use Nexus\Assert\Assert;
use Nexus\Mcp\Core\Exception\InvalidParamsException;
use Nexus\Mcp\Core\SafeDisplay;
use Nexus\Mcp\Core\Schema\ContentBlock\TextContent;
use Nexus\Mcp\Core\Schema\Cursor;
use Nexus\Mcp\Core\Schema\Enum\CacheScope;
use Nexus\Mcp\Core\Schema\Result\CallToolResult;
use Nexus\Mcp\Core\Schema\Result\InputRequiredResult;
use Nexus\Mcp\Core\Schema\Result\ListToolsResult;
use Nexus\Mcp\Core\Schema\Tool\Tool;
use Nexus\Mcp\Core\Validation\IconSrcValidator;
use Nexus\Mcp\Core\Validation\IdentifierNameValidator;
use Nexus\Mcp\Server\CursorPaginator;
use Nexus\Mcp\Server\Exception\ToolNotFoundException;
use Nexus\Mcp\Server\Exception\ToolOutputValidationException;
use Nexus\Mcp\Server\ServerContext;
use Nexus\Mcp\Server\Validation\OpisSchemaValidator;
use Nexus\Mcp\Server\Validation\SchemaValidatorInterface;
use Nexus\Mcp\Server\Validation\SchemaViolation;

/**
 * In-memory implementation of `MutableToolStoreInterface`.
 */
final class ToolStore implements MutableToolStoreInterface
{
    private readonly CursorPaginator $paginator;

    /**
     * @var list<\Closure(): void>
     */
    private array $listChangedListeners = [];

    /**
     * @param array<int|non-empty-string, ToolEntry> $entries
     */
    public function __construct(
        private array $entries = [],
        int $pageSize = CursorPaginator::DEFAULT_PAGE_SIZE,
        private readonly SchemaValidatorInterface $validator = new OpisSchemaValidator(),
        private readonly int $ttlMs = 0,
        private readonly CacheScope $cacheScope = CacheScope::Private,
    ) {
        foreach ($entries as $key => $entry) {
            IdentifierNameValidator::validate($entry->tool->name, 'tool "name"');
            IconSrcValidator::validate($entry->tool->icons, 'tool');
            Assert::that($entry->tool->name)->isIdentical(
                (string) $key,
                'Tool store entry key "{other}" must match its tool name "{value}".',
            );
        }

        Assert::that($pageSize)->isPositiveInt('Tool store page size must be a positive integer, {value} given.');
        Assert::that($ttlMs)->isNaturalInt('Tool store TTL must be a non-negative integer, {value} given.');

        $this->paginator = new CursorPaginator($pageSize);
    }

    #[\Override]
    public function onListChanged(\Closure $listener): void
    {
        $this->listChangedListeners[] = $listener;
    }

    #[\Override]
    public function addTool(Tool $tool, ToolExecutorInterface $executor): void
    {
        IdentifierNameValidator::validate($tool->name, 'tool "name"');
        IconSrcValidator::validate($tool->icons, 'tool');

        $this->entries[$tool->name] = new ToolEntry($tool, $executor);

        $this->announceListChange();
    }

    #[\Override]
    public function removeTool(string $name): bool
    {
        if (! \array_key_exists($name, $this->entries)) {
            return false;
        }

        unset($this->entries[$name]);

        $this->announceListChange();

        return true;
    }

    #[\Override]
    public function list(?Cursor $cursor): ListToolsResult
    {
        $page = $this->paginator->paginate($this->entries, $cursor);

        return new ListToolsResult(
            tools: array_map(static fn(ToolEntry $entry): Tool => $entry->tool, $page->entries),
            ttlMs: $this->ttlMs,
            cacheScope: $this->cacheScope,
            nextCursor: $page->nextCursor,
        );
    }

    #[\Override]
    public function call(string $name, ?array $arguments, ServerContext $context): CallToolResult|InputRequiredResult
    {
        $entry = $this->entries[$name] ?? throw new ToolNotFoundException($name, $context->requestId);

        $tool = $entry->tool;

        $encoded = $tool->jsonSerialize();
        $inputData = null === $arguments || [] === $arguments ? new \stdClass() : $arguments;

        if (\is_array($inputData) && array_is_list($inputData)) {
            $inputData = (object) $inputData;
        }

        $inputErrors = $this->validator->validate($inputData, (array) $encoded['inputSchema']);

        if ([] !== $inputErrors) {
            $violations = implode(' ', array_map(
                static fn(SchemaViolation $violation): string => $violation->message,
                $inputErrors,
            ));

            return $this->refuseArguments($name, $violations);
        }

        try {
            $result = $entry->executor->execute($arguments, $context);
        } catch (InvalidParamsException $e) {
            return $this->refuseArguments($name, $e->getMessage());
        }

        if ($result instanceof InputRequiredResult) {
            return $result;
        }

        if (null !== $tool->outputSchema && true !== $result->isError) {
            if (null === $result->structuredContent) {
                throw new ToolOutputValidationException($name, []);
            }

            $outputSchema = (array) ($encoded['outputSchema'] ?? []);
            $outputErrors = $this->validator->validate($result->structuredContent, $outputSchema);

            if ([] === $result->structuredContent && [] !== $outputErrors) {
                $result = new CallToolResult(
                    content: $result->content,
                    structuredContent: new \stdClass(),
                    isError: $result->isError,
                    meta: $result->meta,
                );
                $outputErrors = $this->validator->validate($result->structuredContent, $outputSchema);
            }

            if ([] !== $outputErrors) {
                throw new ToolOutputValidationException($name, $outputErrors);
            }
        }

        return $result;
    }

    private function refuseArguments(string $name, string $cause): CallToolResult
    {
        return new CallToolResult(
            content: [new TextContent(
                text: SafeDisplay::sanitiseCause(\sprintf('Invalid arguments for tool "%s": %s', $name, $cause)),
            )],
            isError: true,
        );
    }

    private function announceListChange(): void
    {
        foreach ($this->listChangedListeners as $listener) {
            $listener();
        }
    }
}
