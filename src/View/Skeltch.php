<?php

namespace Glowie\Core\View;

use Glowie\Core\Exception\FileException;
use Glowie\Core\Element;
use Config;
use Util;

/**
 * Templating engine for Glowie application.
 * @category Templating engine
 * @package glowieframework/glowie-core
 * @author Glowie
 * @copyright Copyright (c) Glowie
 * @license MIT
 * @link https://glowie.gabrielsilva.dev.br
 * @see https://glowie.gabrielsilva.dev.br/docs/latest/extra/skeltch
 */
class Skeltch
{

    /**
     * Custom directives.
     * @var array
     */
    private static $directives = [];

    /**
     * Stack of loop pointers (for nested loops).
     * @var int
     */
    private static $loops = [];

    /**
     * Runs Skeltch view preprocessor.
     * @param string $filename View to process.
     * @return string Returns the processed file location.
     */
    public static function run(string $filename)
    {
        // Checks for file and cache folder permissions
        $tmpdir = config('skeltch.path', Util::location('storage/cache'));
        if (!is_writable($tmpdir)) throw new FileException(sprintf('Directory "%s" is not writable, please check your chmod settings', $tmpdir));

        // Checks if cache is enabled or should be recompiled
        $tmpfile = $tmpdir . '/' . md5($filename) . '.php';
        if (!config('skeltch.cache', true) || !is_file($tmpfile) || filemtime($tmpfile) < filemtime($filename)) self::compile($filename, $tmpfile);

        // Returns the processed file location
        return $tmpfile;
    }

    /**
     * Sets a custom Skeltch directive.
     * @param string $regex A valid **regex pattern** string. Check docs to see how to format this string correctly.
     * @param string $replacement The **regex substitution** string to replace.
     */
    public static function directive(string $regex, string $replacement)
    {
        self::$directives[$regex] = $replacement;
    }

    /**
     * Compiles a view into a temporary file.
     * @param string $filename View to compile.
     * @param string $target Target file location.
     */
    private static function compile(string $filename, string $target)
    {
        $code = file_get_contents($filename);
        $code = self::compileDirectives($code);
        $code = self::compileEchos($code);
        $code = self::compileLoops($code);
        $code = self::compileIfs($code);
        $code = self::compileFunctions($code);
        $code = self::compileAttributes($code);
        $code = self::compilePHP($code);
        $code = self::compileBlocks($code);
        $code = self::compileComments($code);
        $code = self::compileIgnores($code);
        file_put_contents($target, $code);
    }

    /**
     * Compiles custom directives.
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileDirectives(string $code)
    {
        foreach (self::$directives as $regex => $replacement) {
            $code = preg_replace('~(?<!@){\s*' . $regex . '\s*}~is', $replacement, $code);
        }
        return $code;
    }

    /**
     * Compiles conditional statements.\
     * example: `{ if($condition) }` | `{ /if }`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileIfs(string $code)
    {
        $code = preg_replace('~(?<!@){\s*if\s*\((.+?)\)\s*}~is', '<?php if($1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*isset\s*\((.+?)\)\s*}~is', '<?php if(isset($1)): ?>', $code);
        $code = preg_replace('~(?<!@){\s*empty\s*\((.+?)\)\s*}~is', '<?php if(!isset($1) || is_empty($1)): ?>', $code);
        $code = preg_replace('~(?<!@){\s*notempty\s*\((.+?)\)\s*}~is', '<?php if(isset($1) && !is_empty($1)): ?>', $code);
        $code = preg_replace('~(?<!@){\s*notset\s*\((.+?)\)\s*}~is', '<?php if(!isset($1)): ?>', $code);
        $code = preg_replace('~(?<!@){\s*env\s*\((.+?)\)\s*}~is', '<?php if(config(\'env\') === $1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*lang\s*\((.+?)\)\s*}~is', '<?php if(Babel::getActiveLanguage() === $1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*else\s*if\s*\((.+?)\)\s*}~is', '<?php elseif($1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*else\s*}~is', '<?php else: ?>', $code);
        $code = preg_replace('~(?<!@){\s*auth\s*(?:\((.+?)\))?\s*}~is', '<?php if(auth($1)->check()): ?>', $code);
        $code = preg_replace('~(?<!@){\s*guest\s*(?:\((.+?)\))?\s*}~is', '<?php if(!auth($1)->check()): ?>', $code);
        $code = preg_replace('~(?<!@){\s*session\s*\((.+?)\)\s*}~is', '<?php if(session()->has($1)): $value = session()->get($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*(/if|/isset|/empty|/notempty|/notset|/env|/lang|/auth|/guest|/session)\s*}~is', '<?php endif; ?>', $code);
        return $code;
    }

    /**
     * Compiles layout blocks and stacks.\
     * example: `{ block('name') }` | `{ /block }`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileBlocks(string $code)
    {
        $code = preg_replace('~(?<!@){\s*block\s*\((.+?)\)\s*}~is', '<?php self::startBlock($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*(/block)\s*}~is', '<?php self::endBlock(); ?>', $code);
        $code = preg_replace('~(?<!@){\s*yield\s*\((.+?)\)\s*}~is', '<?php echo self::getBlock($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*push\s*\((.+?)\)\s*}~is', '<?php self::pushStack($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*prepend\s*\((.+?)\)\s*}~is', '<?php self::prependStack($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*(/push|/prepend)\s*}~is', '<?php self::endStack(); ?>', $code);
        $code = preg_replace('~(?<!@){\s*stack\s*\((.+?)\)\s*}~is', '<?php echo self::getStack($1); ?>', $code);
        return $code;
    }

    /**
     * Compiles Glowie functions.\
     * example: `{ url('/') }`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileFunctions(string $code)
    {
        $code = preg_replace('~(?<!@){\s*view\s*\((.+?)\)\s*}~is', '<?php $this->renderView($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*include\s*\((.+?)\)\s*}~is', '<?php $this->renderView($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*layout\s*\((.+?)\)\s*}~is', '<?php $this->renderLayout($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*partial\s*\((.+?)\)\s*}~is', '<?php $this->renderPartial($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*inline\s*\((.+?)\)\s*}~is', '<?php $this->renderInline($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*translate\s*\((.+?)\)\s*}~is', '<?php echo __($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*url\s*\((.+?)\)\s*}~is', '<?php echo url($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*asset\s*\((.+?)\)\s*}~is', '<?php echo asset($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*route\s*\((.+?)\)\s*}~is', '<?php echo route($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*content\s*}~is', '<?php echo $this->getView(); ?>', $code);
        $code = preg_replace('~(?<!@){\s*csrf_field\s*}~is', '<input type="hidden" name="_token" value="<?php echo Util::csrfToken(); ?>">', $code);
        $code = preg_replace('~(?<!@){\s*csrf\s*}~is', '<?php echo Util::csrfToken(); ?>', $code);
        $code = preg_replace('~(?<!@){\s*json\s*\((.+?)\)\s*}~is', '<?php echo Util::jsonEncode($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*class\s*\((.+?)\)\s*}~is', '<?php echo Util::cssArray($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*dump\s*\((.+?)\)\s*}~is', '<?php dd($1); ?>', $code);
        $code = preg_replace('~(?<!@){\s*old\s*\((.+?)\)\s*}~is', '<?php echo request()->old($1); ?>', $code);
        return $code;
    }

    /**
     * Compiles HTML attributes.\
     * example: `{ disabled(true) }`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileAttributes(string $code)
    {
        $attrs = ['checked', 'selected', 'disabled', 'readonly', 'required'];
        foreach ($attrs as $i) {
            $code = preg_replace('~(?<!@){\s*' . $i . '\s*\((.+?)\)\s*}~is', '<?php echo ($1) ? \'' . $i . '\' : \'\'; ?>', $code);
        }
        return $code;
    }

    /**
     * Compiles raw PHP statements.\
     * example: `{% $code %}`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compilePHP(string $code)
    {
        return preg_replace('~(?<!@){\s*%\s*(.+?)\s*%\s*}~is', '<?php $1 ?>', $code);
    }

    /**
     * Compiles loop statements.\
     * example: `{foreach($variable as $key => $value)}` | `{/foreach}`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileLoops(string $code)
    {
        $code = self::compileForEachs($code);
        $code = preg_replace('~(?<!@){\s*for\s*\((.+?)\)\s*}~is', '<?php for($1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*switch\s*\((.+?)\)\s*}~is', '<?php switch($1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*while\s*\((.+?)\)\s*}~is', '<?php while($1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*case\s*\((.+?)\)\s*}~is', '<?php case($1): ?>', $code);
        $code = preg_replace('~(?<!@){\s*default\s*}~is', '<?php default: ?>', $code);
        $code = preg_replace('~(?<!@){\s*/foreach\s*}~is', '<?php endforeach; $loop = self::popLoop(); ?>', $code);
        $code = preg_replace('~(?<!@){\s*/for\s*}~is', '<?php endfor; ?>', $code);
        $code = preg_replace('~(?<!@){\s*/switch\s*}~is', '<?php endswitch; ?>', $code);
        $code = preg_replace('~(?<!@){\s*/while\s*}~is', '<?php endwhile; ?>', $code);
        $code = preg_replace('~(?<!@){\s*break ?(\d+)?\s*}~is', '<?php break${1:+ $1}; ?>', $code);
        $code = preg_replace('~(?<!@){\s*continue\s*}~is', '<?php continue; ?>', $code);
        return $code;
    }

    /**
     * Compiles foreach statements with loop variable.\
     * example: `{foreach($variable as $key => $value)}` | `{/foreach}`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileForEachs(string $code)
    {
        return preg_replace_callback('~(?<!@){\s*foreach\s*\((.+?)\s+as\s+(.+?)(\s+=>\s+(.*?))?\)\s*}~is', function ($matches) {
            if (isset($matches[4])) {
                return sprintf('<?php self::pushLoop(); foreach(%s as %s => %s): $loop = self::getLoop(%s); ?>', $matches[1], $matches[2], $matches[4], $matches[1]);
            } else {
                return sprintf('<?php self::pushLoop(); foreach(%s as %s): $loop = self::getLoop(%s); ?>', $matches[1], $matches[2], $matches[1]);
            }
        }, $code, -1, $count, PREG_UNMATCHED_AS_NULL);
    }

    /**
     * Starts a new loop pointer.
     */
    public static function pushLoop()
    {
        self::$loops[] = ['index' => -1, 'data' => null];
    }

    /**
     * Ends the current loop pointer.
     * @return Element|null Returns the parent loop data, or null if there is none.
     */
    public static function popLoop()
    {
        array_pop(self::$loops);
        if (empty(self::$loops)) return null;
        return self::$loops[array_key_last(self::$loops)]['data'];
    }

    /**
     * Resets the loop pointer.
     * @deprecated Kept for views compiled by older versions. Use `pushLoop()` instead.
     */
    public static function resetLoop()
    {
        self::pushLoop();
    }

    /**
     * Gets the loop info for the current foreach loop.
     * @param mixed $variable The variable being iterated in the foreach loop.
     * @return Element Returns an Element with the loop data.
     */
    public static function getLoop($variable)
    {
        if (empty(self::$loops)) self::pushLoop();
        $i = array_key_last(self::$loops);
        $index = ++self::$loops[$i]['index'];
        $count = is_countable($variable) ? count($variable) : 0;
        $data = element([
            'index' => $index,
            'iteration' => $index + 1,
            'remaining' => $count - $index - 1,
            'count' => $count,
            'first' => $index == 0,
            'last' => $index == ($count - 1),
            'even' => $index % 2 == 0,
            'odd' => $index % 2 != 0,
            'depth' => $i + 1,
            'parent' => $i > 0 ? self::$loops[$i - 1]['data'] : null
        ]);
        self::$loops[$i]['data'] = $data;
        return $data;
    }

    /**
     * Compiles echo statements.\
     * example: `{{ $var }}` | `{{!! $var !!}}`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileEchos(string $code)
    {
        $code = preg_replace('~(?<!@){{\s*!!\s*(.+?)\s*!!\s*}}~is', '<?php echo $1; ?>', $code);
        $code = preg_replace('~(?<!@){{\s*(.+?)\s*}}~is', '<?php echo htmlspecialchars($1); ?>', $code);
        return $code;
    }

    /**
     * Compiles comments.\
     * example: `{# this is a comment #}`
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileComments(string $code)
    {
        return preg_replace('~(?<!@){\s*#\s*(.+?)\s*#\s*}~is', '<?php /* $1 */ ?>', $code);
    }

    /**
     * Compiles ignored statements.
     * @param string $code Code to compile.
     * @return string Returns the compiled code.
     */
    private static function compileIgnores(string $code)
    {
        return preg_replace('~@{~is', '{', $code);
    }
}
