<?php
declare(strict_types=1);

/**
 * Small, dependency-free GraphQL executor.
 *
 * It supports the subset the storefront uses: queries/mutations, aliases,
 * variables, arguments (scalars, enums, lists, objects) and nested selections.
 * Resolvers return plain PHP arrays; any value may be a Closure that receives
 * the field arguments and is evaluated only when the field is selected.
 * Lenient on purpose: unknown fields resolve to null instead of failing, and
 * an array with a "__scalar" key is returned as that scalar when no
 * sub-selection is requested (e.g. `price` vs `price { regular { text } }`).
 */
final class GqlParser
{
    private array $tokens = [];
    private int $pos = 0;

    public function parse(string $source): array
    {
        $this->tokenize($source);
        $operation = null;
        $fragments = [];
        while (!$this->at('EOF')) {
            if ($this->peekValue() === 'fragment') {
                $this->next();
                $name = $this->expect('NAME');
                $this->expectName('on');
                $this->expect('NAME');
                $fragments[$name] = $this->selectionSet();
                continue;
            }
            $op = ['type' => 'query', 'name' => null, 'vars' => [], 'selections' => []];
            if ($this->at('NAME') && in_array($this->peekValue(), ['query', 'mutation', 'subscription'], true)) {
                $op['type'] = $this->next()[1];
                if ($this->at('NAME')) {
                    $op['name'] = $this->next()[1];
                }
                if ($this->atPunct('(')) {
                    $op['vars'] = $this->variableDefinitions();
                }
            }
            $op['selections'] = $this->selectionSet();
            $operation ??= $op;
        }
        if ($operation === null) {
            throw new ApiError('Empty GraphQL document.');
        }
        $operation['fragments'] = $fragments;
        return $operation;
    }

    private function tokenize(string $s): void
    {
        $this->tokens = [];
        $this->pos = 0;
        $len = strlen($s);
        $i = 0;
        while ($i < $len) {
            $c = $s[$i];
            if (ctype_space($c) || $c === ',' || $c === "\xEF") {
                $i++;
                continue;
            }
            if ($c === '#') {
                while ($i < $len && $s[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            if (str_starts_with(substr($s, $i, 3), '...')) {
                $this->tokens[] = ['PUNCT', '...'];
                $i += 3;
                continue;
            }
            if (strpos('{}()[]:!$=@|&', $c) !== false) {
                $this->tokens[] = ['PUNCT', $c];
                $i++;
                continue;
            }
            if ($c === '"') {
                if (substr($s, $i, 3) === '"""') {
                    $end = strpos($s, '"""', $i + 3);
                    $end = $end === false ? $len : $end;
                    $this->tokens[] = ['STRING', substr($s, $i + 3, $end - $i - 3)];
                    $i = $end + 3;
                    continue;
                }
                $j = $i + 1;
                $buf = '';
                while ($j < $len && $s[$j] !== '"') {
                    if ($s[$j] === '\\' && $j + 1 < $len) {
                        $buf .= $s[$j] . $s[$j + 1];
                        $j += 2;
                        continue;
                    }
                    $buf .= $s[$j++];
                }
                $decoded = json_decode('"' . $buf . '"');
                $this->tokens[] = ['STRING', is_string($decoded) ? $decoded : stripslashes($buf)];
                $i = $j + 1;
                continue;
            }
            if ($c === '-' || ctype_digit($c)) {
                preg_match('/-?\d+(\.\d+)?([eE][+-]?\d+)?/A', $s, $m, 0, $i);
                $this->tokens[] = [str_contains($m[0], '.') || stripos($m[0], 'e') !== false ? 'FLOAT' : 'INT', $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/[_A-Za-z][_0-9A-Za-z]*/A', $s, $m, 0, $i)) {
                $this->tokens[] = ['NAME', $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            throw new ApiError('Syntax Error: unexpected character "' . $c . '".');
        }
        $this->tokens[] = ['EOF', null];
    }

    private function at(string $type): bool { return $this->tokens[$this->pos][0] === $type; }
    private function atPunct(string $p): bool { return $this->tokens[$this->pos] === ['PUNCT', $p]; }
    private function peekValue() { return $this->tokens[$this->pos][1]; }
    private function next(): array { return $this->tokens[$this->pos++]; }

    private function expect(string $type)
    {
        if (!$this->at($type)) {
            throw new ApiError('Syntax Error: expected ' . $type . ', found "' . $this->peekValue() . '".');
        }
        return $this->next()[1];
    }

    private function expectName(string $name): void
    {
        if ($this->expect('NAME') !== $name) {
            throw new ApiError('Syntax Error: expected "' . $name . '".');
        }
    }

    private function expectPunct(string $p): void
    {
        if (!$this->atPunct($p)) {
            throw new ApiError('Syntax Error: expected "' . $p . '", found "' . $this->peekValue() . '".');
        }
        $this->pos++;
    }

    private function variableDefinitions(): array
    {
        $vars = [];
        $this->expectPunct('(');
        while (!$this->atPunct(')')) {
            $this->expectPunct('$');
            $name = $this->expect('NAME');
            $this->expectPunct(':');
            $this->typeRef();
            $default = null;
            if ($this->atPunct('=')) {
                $this->pos++;
                $default = $this->value(true);
            }
            $vars[$name] = $default;
        }
        $this->expectPunct(')');
        return $vars;
    }

    private function typeRef(): void
    {
        if ($this->atPunct('[')) {
            $this->pos++;
            $this->typeRef();
            $this->expectPunct(']');
        } else {
            $this->expect('NAME');
        }
        if ($this->atPunct('!')) {
            $this->pos++;
        }
    }

    private function selectionSet(): array
    {
        $this->expectPunct('{');
        $fields = [];
        while (!$this->atPunct('}')) {
            if ($this->atPunct('...')) {
                $this->pos++;
                if ($this->peekValue() === 'on') {
                    $this->pos++;
                    $this->expect('NAME');
                    $fields[] = ['spread' => null, 'inline' => $this->selectionSet()];
                } else {
                    $fields[] = ['spread' => $this->expect('NAME')];
                }
                continue;
            }
            $name = $this->expect('NAME');
            $alias = $name;
            if ($this->atPunct(':')) {
                $this->pos++;
                $name = $this->expect('NAME');
            }
            $args = [];
            if ($this->atPunct('(')) {
                $this->pos++;
                while (!$this->atPunct(')')) {
                    $argName = $this->expect('NAME');
                    $this->expectPunct(':');
                    $args[$argName] = $this->value(false);
                }
                $this->pos++;
            }
            while ($this->atPunct('@')) { // ignore directives
                $this->pos++;
                $this->expect('NAME');
                if ($this->atPunct('(')) {
                    while (!$this->atPunct(')')) {
                        $this->pos++;
                    }
                    $this->pos++;
                }
            }
            $selections = $this->atPunct('{') ? $this->selectionSet() : null;
            $fields[] = ['alias' => $alias, 'name' => $name, 'args' => $args, 'selections' => $selections];
        }
        $this->pos++;
        return $fields;
    }

    /** Values are returned as ['var', name] for variables, otherwise as plain PHP values. */
    private function value(bool $const)
    {
        $t = $this->next();
        switch ($t[0]) {
            case 'STRING': return $t[1];
            case 'INT': return (int) $t[1];
            case 'FLOAT': return (float) $t[1];
            case 'NAME':
                return match ($t[1]) { 'true' => true, 'false' => false, 'null' => null, default => $t[1] };
            case 'PUNCT':
                if ($t[1] === '$' && !$const) {
                    return ['__var' => $this->expect('NAME')];
                }
                if ($t[1] === '[') {
                    $list = [];
                    while (!$this->atPunct(']')) {
                        $list[] = $this->value($const);
                    }
                    $this->pos++;
                    return $list;
                }
                if ($t[1] === '{') {
                    $obj = [];
                    while (!$this->atPunct('}')) {
                        $key = $this->expect('NAME');
                        $this->expectPunct(':');
                        $obj[$key] = $this->value($const);
                    }
                    $this->pos++;
                    return $obj;
                }
        }
        throw new ApiError('Syntax Error: unexpected value.');
    }
}

final class Gql
{
    private array $vars;
    private array $fragments = [];

    /** @param array<string, callable> $rootResolvers */
    public function __construct(private array $rootResolvers) {}

    public function execute(string $query, array $variables = []): array
    {
        try {
            $op = (new GqlParser())->parse($query);
        } catch (ApiError $e) {
            return ['errors' => [['message' => $e->getMessage()]]];
        }
        $this->vars = $variables + array_filter($op['vars'], static fn($v) => $v !== null);
        $this->fragments = $op['fragments'];
        $data = [];
        $errors = [];
        foreach ($this->expand($op['selections']) as $field) {
            try {
                if ($field['name'] === '__typename') {
                    $data[$field['alias']] = $op['type'] === 'mutation' ? 'Mutation' : 'Query';
                    continue;
                }
                $resolver = $this->rootResolvers[$field['name']] ?? null;
                if ($resolver === null) {
                    throw new ApiError('Cannot query field "' . $field['name'] . '" on type "Query".');
                }
                $value = $resolver($this->args($field['args']));
                $data[$field['alias']] = $this->project($value, $field['selections']);
            } catch (ApiError $e) {
                $data[$field['alias']] = null;
                $errors[] = ['message' => $e->getMessage(), 'path' => [$field['alias']]];
            }
        }
        $out = ['data' => $data];
        if ($errors) {
            $out['errors'] = $errors;
        }
        return $out;
    }

    private function expand(array $selections): array
    {
        $out = [];
        foreach ($selections as $s) {
            if (array_key_exists('spread', $s)) {
                $inner = $s['inline'] ?? ($this->fragments[$s['spread']] ?? []);
                array_push($out, ...$this->expand($inner));
            } else {
                $out[] = $s;
            }
        }
        return $out;
    }

    private function args(array $args): array
    {
        $resolve = function ($v) use (&$resolve) {
            if (is_array($v) && array_key_exists('__var', $v) && count($v) === 1) {
                return $this->vars[$v['__var']] ?? null;
            }
            return is_array($v) ? array_map($resolve, $v) : $v;
        };
        return array_map($resolve, $args);
    }

    private function project($value, ?array $selections, array $args = [])
    {
        if ($value instanceof Closure) {
            $value = $value($args);
        }
        if ($value === null || !is_array($value)) {
            return $value;
        }
        $isList = array_is_list($value);
        if ($selections === null) {
            if (!$isList && array_key_exists('__scalar', $value)) {
                return $value['__scalar'];
            }
            return $isList ? array_map(fn($v) => $this->project($v, null), $value) : $this->strip($value);
        }
        if ($isList) {
            return array_map(fn($item) => $this->project($item, $selections), $value);
        }
        $out = [];
        foreach ($this->expand($selections) as $field) {
            $raw = $value[$field['name']] ?? null;
            $out[$field['alias']] = $this->project($raw, $field['selections'], $this->args($field['args']));
        }
        return $out;
    }

    private function strip(array $value): array
    {
        $out = [];
        foreach ($value as $k => $v) {
            if ($k === '__scalar' || $v instanceof Closure) {
                continue;
            }
            $out[$k] = is_array($v) ? $this->strip($v) : $v;
        }
        return $out;
    }
}
