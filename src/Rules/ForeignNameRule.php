<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Rules;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStanCrucible\Coverage\DeclaredNames;

use function ltrim;
use function sprintf;

/**
 * A name another package owns, used in the project's own files, by what
 * crucible.php declares (Crucible's D-200): a declared one is Crucible's
 * answer for vendor code the project cannot edit, so its own code imports
 * Crucible's class; an undeclared one that no installed package declares is
 * answered only once crucible.php declares it. `crucible doctor` and
 * `crucible migrate-names` say the same; here an editor running PHPStan shows
 * it on the line. Read from Crucible's `declared-names.json`; silent without it.
 *
 * @implements Rule<FileNode>
 */
final readonly class ForeignNameRule implements Rule
{
    public function __construct(
        private DeclaredNames $declared,
        private ReflectionProvider $reflection,
    ) {}

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if ($this->declared->file === null) {
            return [];
        }

        // A new declaration has to re-judge the file, not replay the cached answer.
        $scope->trackFileDependency($this->declared->file);

        $errors = [];
        $seen   = [];

        foreach ((new NodeFinder())->findInstanceOf($node->getNodes(), Name::class) as $name) {
            $resolved = $this->resolved($name);
            $answer   = $this->declared->of($resolved);
            $key      = $name->getStartLine() . "\0" . $resolved;

            if ($answer === null || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            if ($answer['declared']) {
                $errors[] = RuleErrorBuilder::message(sprintf('%s is answered by Crucible for vendor code only (%s).', $resolved, $answer['declaration']))
                    ->identifier('crucible.foreignName')
                    ->tip(sprintf('Import %s instead; crucible migrate-names --auto-fix rewrites it.', $answer['target']))
                    ->line($name->getStartLine())
                    ->build();

                continue;
            }

            if (!$this->reflection->hasClass($resolved)) {
                $errors[] = RuleErrorBuilder::message(sprintf('%s is answered by Crucible only when crucible.php declares %s.', $resolved, $answer['declaration']))
                    ->identifier('crucible.undeclaredName')
                    ->tip(sprintf('Declare %s for code you cannot edit; your own code imports %s.', $answer['declaration'], $answer['target']))
                    ->line($name->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    /** The name as PHP resolves it: the resolver's answer when it gave one. */
    private function resolved(Name $name): string
    {
        $resolved = $name->getAttribute('resolvedName');

        return ltrim($resolved instanceof Name ? $resolved->toString() : $name->toString(), '\\');
    }
}
