<?php

use App\Http\Middleware\SetLocale;
use Hop\Ui\Locales;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/*
| The messages Laravel writes under a form field, in the nine languages. The code is read for every field and every rule
| it validates; each needs a text in lang/<language>/validation.php (rules) and lang/<language>/form-fields.php (names).
| When this fails after a new rule or field: add the text in all nine languages. validation.php and this test are the same
| files in HEL.ink, LinkHop and BioHop.
*/

/** The fields and rules the code validates: ['fields' => list, 'rules' => list]. */
function validatedInCode(): array
{
    static $found = null;
    if ($found !== null) {
        return $found;
    }
    $finder = new NodeFinder;
    $parser = (new ParserFactory)->createForHostVersion();
    $fields = $rules = [];
    $dirs = array_filter([app_path(), base_path('routes'), ...glob(base_path('packages/*/src'))], 'is_dir');
    foreach ($dirs as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            $ast = (new NodeTraverser(new NameResolver))->traverse($parser->parse($code));
            $assigned = [];
            foreach ([Expr\Assign::class, Expr\AssignOp::class] as $kind) {
                foreach ($finder->findInstanceOf($ast, $kind) as $a) {
                    if ($a->var instanceof Expr\Variable && is_string($a->var->name)) {
                        $assigned[$a->var->name][] = $a->expr;
                    }
                }
            }
            $class = $finder->findFirstInstanceOf($ast, Node\Stmt\Class_::class)?->namespacedName?->toString();

            // The arrays that hold rules: what the validate calls are given, and what a function named ...Rule(s) returns.
            $arrays = [];
            foreach ($finder->findInstanceOf($ast, Expr\CallLike::class) as $call) {
                if ($call instanceof Expr\New_ || $call->isFirstClassCallable()) {
                    continue;
                }
                $name = $call->name instanceof Node\Name ? $call->name->getLast() : ($call->name->name ?? null);
                $at = match (true) {
                    $name === 'validate' => 0,
                    in_array($name, ['validateWithBag', 'validator'], true) => 1,
                    $name === 'make' && $call instanceof Expr\StaticCall && $call->class instanceof Node\Name && $call->class->getLast() === 'Validator' => 1,
                    default => null,
                };
                if ($at !== null && isset($call->getArgs()[$at])) {
                    $arrays[] = $call->getArgs()[$at]->value;
                }
            }
            foreach ($finder->find($ast, fn ($n) => ($n instanceof Node\Stmt\ClassMethod || $n instanceof Node\Stmt\Function_) && preg_match('/rules?$/i', $n->name->name)) as $function) {
                foreach ($finder->findInstanceOf($function->stmts ?? [], Node\Stmt\Return_::class) as $return) {
                    $arrays[] = $return->expr;
                }
            }
            $open = fn ($expr) => $expr instanceof Expr\Variable && is_string($expr->name) ? ($assigned[$expr->name] ?? []) : [$expr];
            foreach (Arr::flatten(array_map($open, $arrays), 1) as $array) {
                foreach ($array instanceof Expr\Array_ ? $array->items : [] as $item) {
                    if ($item->key instanceof Node\Scalar\String_) {
                        $fields[] = $item->key->value;
                    } elseif ($item->key !== null) {
                        // The field name is in a variable: the picture uploads of the bio editor.
                        array_push($fields, 'icon', 'logo', 'thumbnail');
                    }
                    array_push($rules, ...ruleNames($item->value, $assigned, $class, $item->key !== null));
                }
            }
            // A closure rule that names the text itself: $fail('validation.regex')->translate(), __('validation.in').
            preg_match_all('/[\'"]validation\.([a-z_.]+)[\'"]/', $code, $m);
            array_push($rules, ...$m[1]);
        }
    }

    // An upload PHP refused (over upload_max_filesize) is reported by a rule nobody writes down.
    if (array_intersect(['file', 'image'], $rules)) {
        $rules[] = 'uploaded';
    }

    return $found = ['fields' => array_values(array_unique($fields)), 'rules' => array_values(array_unique($rules))];
}

/** @return list<string> rule names in snake case, as in validation.php */
function ruleNames(?Node $rule, array $assigned, ?string $class, bool $pipes, int $depth = 0): array
{
    $names = fn (?Node $n, bool $p = false) => ruleNames($n, $assigned, $class, $p, $depth + 1);
    $fromValue = function (mixed $value) use (&$fromValue): array {
        return match (true) {
            is_string($value) => [Str::snake(Str::before($value, ':'))],
            is_array($value) => array_merge(...array_map($fromValue, array_values($value))),
            default => [],
        };
    };
    if ($depth > 8) {
        return [];
    }
    if ($rule instanceof Expr\Array_) {
        return array_merge(...array_map(fn ($item) => $names($item->value), $rule->items));
    }
    if ($rule instanceof Expr\Ternary) {
        return array_merge($names($rule->if, $pipes), $names($rule->else, $pipes));
    }
    if ($rule instanceof Expr\Variable && is_string($rule->name)) {
        return array_merge(...array_map(fn ($e) => $names($e, $pipes), $assigned[$rule->name] ?? []));
    }
    if ($rule instanceof Expr\MethodCall) {
        return $names($rule->var); // Rule::unique(...)->ignore(...)
    }
    if ($rule instanceof Expr\StaticCall && $rule->class instanceof Node\Name && $rule->name instanceof Node\Identifier) {
        $of = in_array($rule->class->toString(), ['self', 'static'], true) ? $class : $rule->class->toString();
        if ($of === Rule::class) {
            return [Str::snake(preg_replace('/(?<=required|prohibited)If$/', '', $rule->name->name))];
        }
        if ($of === Password::class) {
            return ['min', 'password'];
        }
        // A helper of the app such as CssValue::color(30): ask it. Its numbers do not matter, only the rules it returns.
        $helper = new ReflectionMethod($of, $rule->name->name);

        return $helper->getReturnType()?->__toString() === 'array' && $helper->getNumberOfRequiredParameters() <= 1
            ? $fromValue($helper->invokeArgs(null, $helper->getNumberOfRequiredParameters() ? [30] : [])) : [];
    }
    $text = '';
    $parts = [$rule];
    while ($parts !== []) {
        $part = array_shift($parts);
        if ($part instanceof Expr\BinaryOp\Concat) {
            array_unshift($parts, $part->left, $part->right);
        } elseif ($part instanceof Node\Scalar\InterpolatedString) {
            array_unshift($parts, ...$part->parts);
        } else {
            $text .= $part instanceof Node\Scalar\String_ || $part instanceof Node\InterpolatedStringPart ? $part->value : '0';
        }
    }

    return $text === '0' ? [] : array_map(fn ($r) => Str::snake(Str::before($r, ':')), $pipes ? explode('|', $text) : [$text]);
}

/** Laravel's own English file, flat. */
function laravelTexts(string $group): array
{
    return Arr::dot(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$group}.php"));
}

/** This app's own file, flat; [] when there is none. */
function ownTexts(string $code, string $group): array
{
    return is_file(lang_path("{$code}/{$group}.php")) ? Arr::dot(require lang_path("{$code}/{$group}.php")) : [];
}

function translatedLanguages(): array
{
    return array_values(array_diff(Locales::codes(), ['en']));
}

test('every rule the code uses has a message in every language', function () {
    $english = laravelTexts('validation');
    $used = array_filter(array_keys($english), fn ($key) => in_array(Str::before($key, '.'), validatedInCode()['rules'], true));
    expect(count($used))->toBeGreaterThan(20);
    $missing = [];
    foreach (translatedLanguages() as $code) {
        $own = ownTexts($code, 'validation');
        foreach ($used as $key) {
            if (in_array($own[$key] ?? '', ['', $english[$key]], true)) {
                $missing[] = "lang/{$code}/validation.php: {$key}";
            }
        }
        foreach (array_intersect_key($own, $english) as $key => $text) {
            preg_match_all('/:[a-z]+/i', $text, $has);
            preg_match_all('/:[a-z]+/', $english[$key], $may);
            expect(array_diff(array_map('strtolower', $has[0]), [...$may[0], ':attribute']))->toBe([], "lang/{$code}/validation.php: \"{$key}\" has a placeholder Laravel does not fill");
        }
    }
    expect($missing)->toBe([]);
});

test('every validated field has a name in every language', function () {
    $fields = validatedInCode()['fields'];
    expect(count($fields))->toBeGreaterThan(20);
    $missing = [];
    foreach (Locales::codes() as $code) {
        $names = array_filter((require lang_path("{$code}/form-fields.php"))['names']);
        foreach (array_diff($fields, array_keys($names)) as $field) {
            $missing[] = "lang/{$code}/form-fields.php: {$field}";
        }
    }
    expect($missing)->toBe([]);
});

test('the nine languages hold the same names and the same special messages', function () {
    $english = require lang_path('en/form-fields.php');
    foreach (translatedLanguages() as $code) {
        $own = require lang_path("{$code}/form-fields.php");
        foreach (['names', 'messages'] as $part) {
            expect(array_keys($own[$part]))->toEqualCanonicalizing(array_keys($english[$part]), $code);
        }
        foreach ($own['messages'] as $key => $text) {
            expect($text)->not->toBe($english['messages'][$key], "{$code}: {$key}");
        }
    }
});

test('a refused field is called by its name in the language of the page, never by its raw name', function () {
    foreach (Locales::codes() as $code) {
        app()->setLocale($code);
        foreach ((require lang_path("{$code}/form-fields.php"))['names'] as $field => $name) {
            $data = [];
            data_set($data, str_replace('*', '0', $field), str_repeat('x', 5));
            $message = validator($data, [$field => 'max:1'])->errors()->first();
            expect(mb_strtolower($message))->toContain(mb_strtolower($name));
            if (preg_match('/[_.*]/', $field)) {
                expect($message)->not->toContain($field)->not->toContain(str_replace('*', '0', $field));
            }
        }
    }
});

test('the sign-in, password and page number texts are there when the app uses them', function () {
    $code = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        $code .= file_get_contents($file->getPathname());
    }
    $uses = ['auth' => "/(__|trans)\\('auth\\.(failed|password|throttle)'/", 'passwords' => '/Password::(sendResetLink|reset)\(/', 'pagination' => '/->(simpleP|cursorP|p)aginate\(/'];
    foreach (array_filter($uses, fn ($pattern) => preg_match($pattern, $code)) as $group => $pattern) {
        foreach (translatedLanguages() as $lang) {
            expect(array_diff_key(laravelTexts($group), ownTexts($lang, $group)))->toBe([], "lang/{$lang}/{$group}.php");
        }
    }
    foreach (translatedLanguages() as $lang) {
        expect(trans_choice('(and :count more errors)', 5, ['count' => 5], $lang))->toContain('5')->not->toContain('more error');
    }
});

test('the API keeps answering in English', function () {
    expect(app('router')->getMiddlewareGroups()['api'] ?? [])->not->toContain(SetLocale::class);
});
