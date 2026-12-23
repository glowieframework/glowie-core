<?php

namespace Glowie\Core\Tools;

use Babel;
use Util;
use Exception;
use Glowie\Core\Collection;
use Glowie\Core\Database\Kraken;
use Glowie\Core\Exception\i18nException;
use Glowie\Core\Resources\ValidationMessages;

/**
 * Data validator for Glowie application.
 * @category Data validation
 * @package glowieframework/glowie-core
 * @author Glowie
 * @copyright Copyright (c) Glowie
 * @license MIT
 * @link https://glowie.gabrielsilva.dev.br
 * @see https://glowie.gabrielsilva.dev.br/docs/latest/forms-and-data/data-validation
 */
class Validator
{

    /**
     * Validation errors.
     * @var array
     */
    private $errors = [];

    /**
     * Validation context.
     * @var array
     */
    private $context = [];

    /**
     * Validation messages.
     * @var array
     */
    private $messages = [];

    /**
     * Custom validation rules.
     * @var array
     */
    private static $custom = [];

    /**
     * Creates a new instance of the Validator in a static-binding.
     * @return Validator New instance of the Validator.
     */
    public static function make()
    {
        return new static;
    }

    /**
     * Sets a custom validation rule. This rule is persisted through all `Validator` instances.
     * @param string $rule Custom rule name.
     * @param callable $callback A validation function that receives the data as the first parameter and returns a boolean if valid.
     */
    public static function setCustomRule(string $rule, callable $callback)
    {
        self::$custom[$rule] = $callback;
    }

    /**
     * Returns a Collection with the latest validation errors.
     * @return Collection Returns a Collection with the fetched errors.
     */
    public function getErrors()
    {
        return collect($this->errors, true);
    }

    /**
     * Gets the validation error messages.
     * @param string|null $lang (Optional) Language name to get the messages from. Leave empty to use the current active language.
     * @return ValidationMessages Returns an object with the validation error messages.
     */
    public function getMessages(?string $lang = null)
    {
        // Prepares the result
        $messages = [];

        // Loops through the errors
        foreach ($this->errors as $field => $rule) {
            // Initializes the field messages
            if (!isset($messages[$field])) $messages[$field] = [];

            // Checks for an array of rules
            if (is_array($rule)) {
                foreach ($rule as $name) {
                    // Checks for custom message
                    $messages[$field][] = $this->getMessage($field, $name, $lang);
                }
            } else {
                // Checks for custom message
                $messages[$field][] = $this->getMessage($field, $rule, $lang);
            }
        }

        // Returns the messages
        return new ValidationMessages($messages);
    }

    /**
     * Gets the error message of a field rule.
     * @param string $field Field name.
     * @param string $rule Rule name.
     * @param string|null $lang (Optional) Language name to get the message from.
     * @return string Returns the custom message, the translated message or a default message.
     */
    private function getMessage(string $field, string $rule, ?string $lang = null)
    {
        // Checks for custom message
        $key = "$field.$rule";
        if (!empty($this->messages[$key])) return $this->messages[$key];

        // Checks for translated message
        try {
            $message = __("validation.$rule", ['field' => $field], $lang);
            if (is_string($message) && $message !== '') return $message;
        } catch (i18nException $th) {
            // Uses the default message
        }

        // Returns the default message
        return "The $field field failed the $rule validation rule.";
    }

    /**
     * Checks if the validation has errors.
     * @param mixed $key (Optional) Item/field key to check for errors. Leave blank to check all.
     * @param string|null $rule (Optional) Specific rule to check for errors in the item/field. Leave blank to check all.
     * @return bool Returns if the validation has the specified errors.
     */
    public function hasErrors($key = null, ?string $rule = null)
    {
        $errors = $this->getErrors();
        if (is_null($key)) return $errors->isNotEmpty();
        if (is_null($rule)) return $errors->has($key);
        return in_array($rule, $errors->get($key, []));
    }

    /**
     * Validates multiple fields with unique validation rules for each one of them.
     * @param mixed $data An Element, Collection or associative array of fields to be validated.
     * @param array $rules Associative array with validation rules for each field.
     * @param bool $bail (Optional) Stop validation of each field after first failure found.
     * @param bool $bailAll (Optional) Stop validation of all fields after first failure found.
     * @param array $customMessages (Optional) An associative array with the custom validation error messages.
     * @return bool Returns true if all rules passed for all fields, false otherwise.
     */
    public function validateFields($data, array $rules, bool $bail = true, bool $bailAll = true, array $customMessages = [])
    {
        // Converts Element data to array
        if (is_object($data) && is_callable([$data, 'toArray'])) $data = $data->toArray();
        if (!Util::isAssociativeArray($rules)) throw new Exception('Validator: Rules must be an associative array for each field/ruleset pairs');
        $this->context = $data;

        // Loops through rules
        $result = true;
        $errors = [];

        foreach ($rules as $field => $ruleset) {
            // Checks for array validation
            if (Util::stringContains($field, '.')) {
                $arrayValues = $this->extractWildcardValues($data, $field);
                if (empty($arrayValues)) continue;

                // Validate the array
                $isValid = $this->validateMultiple(array_values($arrayValues), $ruleset, $bail, $bailAll);
                if (!$isValid) {
                    // Parse the error indexes
                    $paths = array_keys($arrayValues);
                    for ($i = 0; $i < count($paths); $i++) {
                        if (!empty($this->errors[$i])) {
                            $errors[$field] = $this->errors[$i];
                            $errors[$paths[$i]] = $this->errors[$i];
                            $result = false;
                        }
                    }

                    // Stop on bail all
                    if ($bailAll) break;
                }
            } else {
                // Validate single item
                $this->validate($data[$field] ?? null, $ruleset, $bail);

                // Store validation errors
                if (!empty($this->errors)) {
                    $errors[$field] = $this->errors;
                    $result = false;
                }

                // Stop on bail all
                if ($bailAll && !$result) break;
            }
        }

        // Gets the custom messages
        $messages = [];
        if (!empty($errors) && !empty($customMessages)) {
            foreach ($errors as $field => $fieldErrors) {
                foreach ($fieldErrors as $error) {
                    $key = "$field.$error";
                    if (isset($customMessages[$key])) {
                        $messages[$key] = $customMessages[$key];
                    }
                }
            }
        }

        // Stores data and returns the result
        $this->messages = $messages;
        $this->errors = $errors;
        return $result;
    }

    /**
     * Validates multiple values with the same rules for all of them.
     * @param mixed $data Array of values to be validated. You can also use an Element or Collection.
     * @param mixed $rules Validation rules for the data. Can be a single rule, an array of rules or a callable function.
     * @param bool $bail (Optional) Stop validation of each value after first failure found.
     * @param bool $bailAll (Optional) Stop validation of all values after first failure found.
     * @return bool Returns true if all rules passed for all values, false otherwise.
     */
    public function validateMultiple($data, $rules, bool $bail = true, bool $bailAll = true)
    {
        // Converts Element data to array
        if (is_object($data) && is_callable([$data, 'toArray'])) $data = $data->toArray();

        // Get array values only
        $data = array_values($data);

        // Loops through data array
        $errors = [];
        $result = true;

        foreach ($data as $key => $item) {
            // Validate item
            $this->validate($item, $rules, $bail);
            if (!empty($this->errors)) {
                $errors[$key] = $this->errors;
                $result = false;
            };

            // Stop on bail all
            if ($bailAll && !$result) break;
        }

        // Stores errors and returns the result
        $this->errors = $errors;
        return $result;
    }

    /**
     * Validates a single value.
     * @param mixed $data Value to be validated.
     * @param mixed $rules Validation rules for the data. Can be a single rule, an array of rules or a callable function.
     * @param bool $bail (Optional) Stop validation after first failure found.
     * @return bool Returns true if all rules passed, false otherwise.
     */
    public function validate($data, $rules, bool $bail = true)
    {
        // Stores result
        $result = [];

        // Loops through rule array
        foreach ((array)$rules as $rule) {

            // Check for callable rule
            if (!is_string($rule) && is_callable($rule)) {
                $cb = call_user_func_array($rule, [$data]);
                if ($cb === false) $result[] = 'callable';

                // Stop on bail
                if ($bail && !empty($result)) break;
                continue;
            }

            // Parse rule parameters, if available
            $rule = preg_split('/(?<!:):(?!:)/', (string)$rule, 2);
            $type = mb_strtolower($rule[0]);

            // Check type of rule
            switch ($type) {
                // [NULLABLE] - Checks if variable exists before checking the next rules
                case 'nullable':
                case 'optional':
                case 'sometimes':
                    if (!isset($data) || is_empty($data)) break 2;
                    break;

                // [CUSTOM] - Checks for custom rule
                case 'custom':
                case 'callback':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing function for "custom" rule');
                    if (!self::callCustomRule($rule[1], $data)) $result[] = $rule[1];
                    break;

                // [REQUIRED] - Checks if variable is not empty or null
                case 'required':
                    if (!isset($data) || is_empty($data)) $result[] = 'required';
                    break;

                // [MIN] - Checks if variable is bigger or equal than min
                case 'min':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "min" rule');
                    $rule[1] = (int)$rule[1];
                    if (Util::getSize($data) < $rule[1]) $result[] = 'min';
                    break;

                // [MIN_LENGTH] - Checks if variable length is bigger or equal than min
                case 'minlength':
                case 'min_length':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "min_length" rule');
                    $rule[1] = (int)$rule[1];
                    if (mb_strlen((string)$data) < $rule[1]) $result[] = 'min_length';
                    break;

                // [MAX] - Checks if variable is lower or equal than max
                case 'max':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "max" rule');
                    $rule[1] = (int)$rule[1];
                    if (Util::getSize($data) > $rule[1]) $result[] = 'max';
                    break;

                // [MAX_LENGTH] - Checks if variable length is lower or equal than max
                case 'maxlength':
                case 'max_length':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "max_length" rule');
                    $rule[1] = (int)$rule[1];
                    if (mb_strlen((string)$data) > $rule[1]) $result[] = 'max_length';
                    break;

                // [SIZE] - Checks if variable size equals to size
                case 'size':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "size" rule');
                    $rule[1] = (int)$rule[1];
                    if (Util::getSize($data) != $rule[1]) $result[] = 'size';
                    break;

                // [LENGTH] - Checks if variable length equals to length
                case 'length':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "length" rule');
                    $rule[1] = (int)$rule[1];
                    if (mb_strlen((string)$data) != $rule[1]) $result[] = 'length';
                    break;

                // [BETWEEN] - Checks if variable size is between the specified
                case 'between':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "between" rule');
                    $rule[1] = explode(',', $rule[1], 2);
                    if (count($rule[1]) !== 2) throw new Exception('Validator: Between rule must have two values for min and max');
                    $size = Util::getSize($data);
                    if ($size < (int)$rule[1][0] || $size > (int)$rule[1][1]) $result[] = 'between';
                    break;

                // [BETWEEN_LENGTH] - Checks if variable length is between the specified
                case 'betweenlength':
                case 'between_length':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "between_length" rule');
                    $rule[1] = explode(',', $rule[1], 2);
                    if (count($rule[1]) !== 2) throw new Exception('Validator: Between length rule must have two values for min and max');
                    $length = mb_strlen((string)$data);
                    if ($length < (int)$rule[1][0] || $length > (int)$rule[1][1]) $result[] = 'between_length';
                    break;

                // [EMAIL] - Checks if variable is a valid email
                case 'email':
                    if (!is_string($data) || !filter_var($data, FILTER_VALIDATE_EMAIL)) $result[] = 'email';
                    break;

                // [URL] - Checks if variable is a valid URL
                case 'url':
                    if (!is_string($data) || !filter_var($data, FILTER_VALIDATE_URL)) $result[] = 'url';
                    break;

                // [IP] - Checks if variable is a valid IP address
                case 'ip':
                    if (!is_string($data) || !filter_var($data, FILTER_VALIDATE_IP)) $result[] = 'ip';
                    break;

                // [MAC_ADDRESS] - Checks if variable is a valid MAC address
                case 'macaddress':
                case 'mac_address':
                    if (!is_string($data) || !filter_var($data, FILTER_VALIDATE_MAC)) $result[] = 'mac_address';
                    break;

                // [ALPHA] - Checks if variable is alphabetic
                case 'alpha':
                    if (!is_string($data) || !preg_match('/^[a-z]+$/i', $data)) $result[] = 'alpha';
                    break;

                // [NUMERIC] - Checks if variable is a number (loose comparison)
                case 'numeric':
                    if (!is_numeric($data)) $result[] = 'numeric';
                    break;

                // [NUMERIC_STRICT] - Checks if variable is a number (strict comparison)
                case 'numericstrict':
                case 'numeric_strict':
                    if (!is_int($data) && !is_float($data)) $result[] = 'numeric_strict';
                    break;

                // [ALPHA_NUMERIC] - Checks if variable is alphanumeric
                case 'alphanumeric':
                case 'alpha_numeric':
                    if (!is_string($data) || !preg_match('/^[a-z0-9]+$/i', $data)) $result[] = 'alpha_numeric';
                    break;

                // [ALPHA_DASH] - Checks if variable is alphanumeric or has dashes/underscores
                case 'alphadash':
                case 'alpha_dash':
                    if (!is_string($data) || !preg_match('/^[a-z0-9-_]+$/i', $data)) $result[] = 'alpha_dash';
                    break;

                // [UUID] - Checks if variable is a valid universally unique identifier
                case 'uuid':
                    if (!is_string($data) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $data) !== 1) $result[] = 'uuid';
                    break;

                // [REGEX] - Checks if variable matches a regex pattern
                case 'regex':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "regex" rule');
                    if (!is_string($data) || !preg_match($rule[1], $data)) $result[] = 'regex';
                    break;

                // [ARRAY] - Checks if variable is an array
                case 'array':
                    if (!is_array($data)) $result[] = 'array';
                    break;

                // [INDEXED] - Checks if variable is an indexed/numeric array
                case 'indexed':
                    if (Util::isAssociativeArray($data)) $result[] = 'indexed';
                    break;

                // [ASSOC] - Checks if variable is an associative array
                case 'assoc':
                    if (!Util::isAssociativeArray($data)) $result[] = 'assoc';
                    break;

                // [DATE] - Checks if variable is a valid date
                case 'date':
                    if (!is_string($data) || strtotime($data) === false) $result[] = 'date';
                    break;

                // [BEFORE] - Checks if date is before a specific date
                case 'before':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "before" rule');
                    if (!is_string($data) || strtotime($data) >= strtotime($rule[1])) $result[] = 'before';
                    break;

                // [AFTER] - Checks if date is after a specific date
                case 'after':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "after" rule');
                    if (!is_string($data) || strtotime($data) <= strtotime($rule[1])) $result[] = 'after';
                    break;

                // [STRING] - Checks if variable is a string
                case 'string':
                    if (!is_string($data)) $result[] = 'string';
                    break;

                // [INTEGER] - Checks if variable is an integer (loose comparison)
                case 'integer':
                    if (filter_var($data, FILTER_VALIDATE_INT) === false) $result[] = 'integer';
                    break;

                // [INTEGER_STRICT] - Checks if variable is an integer (strict comparison)
                case 'integerstrict':
                case 'integer_strict':
                    if (!is_int($data)) $result[] = 'integer_strict';
                    break;

                // [FLOAT] - Checks if variable is a float (loose comparison)
                case 'float':
                    if (filter_var($data, FILTER_VALIDATE_FLOAT) === false) $result[] = 'float';
                    break;

                // [FLOAT_STRICT] - Checks if variable is a float (strict comparison)
                case 'floatstrict':
                case 'float_strict':
                    if (!is_float($data)) $result[] = 'float_strict';
                    break;

                // [FILE] - Checks if path is an existing file
                case 'file':
                    if (!is_string($data) || !is_file($data)) $result[] = 'file';
                    break;

                // [NOT_FILE] - Check if path is not an existing file
                case 'notfile':
                case 'not_file':
                    if (is_string($data) && is_file($data)) $result[] = 'not_file';
                    break;

                // [UPLOAD] - Checks if variable is an uploaded file through HTTP POST
                case 'upload':
                    if (!is_string($data) || !is_uploaded_file($data)) $result[] = 'upload';
                    break;

                // [DIRECTORY] - Checks if path is an existing directory
                case 'directory':
                    if (!is_string($data) || !is_dir($data)) $result[] = 'directory';
                    break;

                // [NOT_DIRECTORY] - Checks if path is not an existing directory
                case 'notdirectory':
                case 'not_directory':
                    if (is_string($data) && is_dir($data)) $result[] = 'not_directory';
                    break;

                // [MIME] - Checks if file matches a list of mime types
                case 'mime':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "mime" rule');
                    if (!is_string($data) || !is_file($data) || !$this->checkMimes($data, explode(',', $rule[1]))) $result[] = 'mime';
                    break;

                // [NOT_MIME] - Checks if file is not a list of mime types
                case 'notmime':
                case 'not_mime':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "notmime" rule');
                    if (!is_string($data) || !is_file($data) || $this->checkMimes($data, explode(',', $rule[1]))) $result[] = 'not_mime';
                    break;

                // [IN] - Checks if string matches a list of values (loose comparison)
                case 'in':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "in" rule');
                    if (!is_string($data) || !in_array($data, explode(',', $rule[1]))) $result[] = 'in';
                    break;

                // [IN_STRICT] - Checks if string matches a list of values (strict comparison)
                case 'instrict':
                case 'in_strict':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "in_strict" rule');
                    if (!is_string($data) || !in_array($data, explode(',', $rule[1]), true)) $result[] = 'in_strict';
                    break;

                // [NOT_IN] - Checks if string is not in a list of values (loose comparison)
                case 'notin':
                case 'not_in':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "not_in" rule');
                    if (!is_string($data) || in_array($data, explode(',', $rule[1]))) $result[] = 'not_in';
                    break;

                // [NOT_IN_STRICT] - Checks if string is not in a list of values (strict comparison)
                case 'notinstrict':
                case 'not_in_strict':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "not_in_strict" rule');
                    if (!is_string($data) || in_array($data, explode(',', $rule[1]), true)) $result[] = 'not_in_strict';
                    break;

                // [WRITABLE] - Checks if path is a writable directory or file
                case 'writable':
                    if (!is_string($data) || !is_writable($data)) $result[] = 'writable';
                    break;

                // [OBJECT] - Checks if variable is an object
                case 'object':
                    if (!is_object($data)) $result[] = 'object';
                    break;

                // [BOOLEAN] - Checks if variable is a boolean (loose comparison)
                case 'boolean':
                    if (filter_var($data, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null) $result[] = 'boolean';
                    break;

                // [BOOLEAN_STRICT] - Checks if variable is a boolean (strict comparison)
                case 'booleanstrict':
                case 'boolean_strict':
                    if (!is_bool($data)) $result[] = 'boolean_strict';
                    break;

                // [TRUE] - Checks if variable is a truthy value
                case 'true':
                    if (filter_var($data, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== true) $result[] = 'true';
                    break;

                // [FALSE] - Checks if variable is a falsy value
                case 'false':
                    if (filter_var($data, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false) $result[] = 'false';
                    break;

                // [JSON] - Checks if string is valid JSON format
                case 'json':
                    if (!Util::isJson($data)) $result[] = 'json';
                    break;

                // [VALUE] - Checks if variable matches value (loose comparison)
                case 'value':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "value" rule');
                    if ($data != $rule[1]) $result[] = 'value';
                    break;

                // [VALUE] - Checks if variable matches value (strict comparison)
                case 'valuestrict':
                case 'value_strict':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "value_strict" rule');
                    if ($data !== $rule[1]) $result[] = 'value_strict';
                    break;

                // [NOT] - Checks if variable does not match value (loose comparison)
                case 'not':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "not" rule');
                    if ($data == $rule[1]) $result[] = 'not';
                    break;

                // [NOT_STRICT] Checks if variable does not match value (strict comparison)
                case 'notstrict':
                case 'not_strict':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "not_strict" rule');
                    if ($data === $rule[1]) $result[] = 'not_strict';
                    break;

                // [EMPTY] - Check if variable is empty
                case 'empty':
                    if (!is_empty($data)) $result[] = 'empty';
                    break;

                // [ENDS_WITH] - Check if variable ends with string
                case 'endswith':
                case 'ends_with':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "ends_with" rule');
                    if (!is_string($data) || !Util::endsWith($data, $rule[1])) $result[] = 'ends_with';
                    break;

                // [STARTS_WITH] - Check if variable starts with string
                case 'startswith':
                case 'starts_with':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "starts_with" rule');
                    if (!is_string($data) || !Util::startsWith($data, $rule[1])) $result[] = 'starts_with';
                    break;

                // [EXISTS] - Check if data exists in the database
                case 'exists':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "exists" rule');
                    $exists = $this->checkDatabaseExists($data, $rule[1]);
                    if (!$exists) $result[] = 'exists';
                    break;

                // [UNIQUE] - Checks if data does not exists in the database
                case 'unique':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "unique" rule');
                    $exists = $this->checkDatabaseExists($data, $rule[1]);
                    if ($exists) $result[] = 'unique';
                    break;

                // [REQUIRED_WITH] - Checks if variable is present and not empty only if any of the other specified fields are present and not empty
                case 'required_with':
                case 'requiredwith':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "required_with" rule');
                    $required = false;
                    foreach (explode(',', $rule[1]) as $field) {
                        if (isset($this->context[$field]) && !is_empty($this->context[$field])) {
                            $required = true;
                            break;
                        }
                    }
                    if (is_empty($data)) {
                        if (!$required) break 2;
                        $result[] = 'required_with';
                    }
                    break;

                // [REQUIRED_WITH_ALL] - Checks if variable is present and not empty only if all of the other specified fields are present and not empty
                case 'required_with_all':
                case 'requiredwithall':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "required_with_all" rule');
                    $required = true;
                    foreach (explode(',', $rule[1]) as $field) {
                        if (!isset($this->context[$field]) || is_empty($this->context[$field])) {
                            $required = false;
                            break;
                        }
                    }
                    if (is_empty($data)) {
                        if (!$required) break 2;
                        $result[] = 'required_with_all';
                    }
                    break;

                // [REQUIRED_WITHOUT] - Checks if variable is present and not empty only if any of the other specified fields are not present or empty
                case 'required_without':
                case 'requiredwithout':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "required_without" rule');
                    $required = true;
                    foreach (explode(',', $rule[1]) as $field) {
                        if (isset($this->context[$field]) && !is_empty($this->context[$field])) {
                            $required = false;
                            break;
                        }
                    }
                    if (is_empty($data)) {
                        if (!$required) break 2;
                        $result[] = 'required_without';
                    }
                    break;

                // [REQUIRED_WITHOUT_ALL] - Checks if variable is present and not empty only if all of the other specified fields are not present or empty
                case 'required_without_all':
                case 'requiredwithoutall':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "required_without_all" rule');
                    $required = true;
                    foreach (explode(',', $rule[1]) as $field) {
                        if (isset($this->context[$field]) && !is_empty($this->context[$field])) {
                            $required = false;
                            break;
                        }
                    }
                    if (is_empty($data)) {
                        if (!$required) break 2;
                        $result[] = 'required_without_all';
                    }
                    break;

                // [SAME] - Checks if a field matches another field value (loose comparison)
                case 'same':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "same" rule');
                    if (!isset($this->context[$rule[1]]) || $this->context[$rule[1]] != $data) $result[] = 'same';
                    break;

                // [SAME_STRICT] - Checks if a field matches another field value (strict comparison)
                case 'same_strict':
                case 'samestrict':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "same_strict" rule');
                    if (!isset($this->context[$rule[1]]) || $this->context[$rule[1]] !== $data) $result[] = 'same_strict';
                    break;

                // [DIFFERENT] - Checks if a field is different from another field value (loose comparison)
                case 'different':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "different" rule');
                    if (isset($this->context[$rule[1]]) && $this->context[$rule[1]] == $data) $result[] = 'different';
                    break;

                // [DIFFERENT_STRICT] - Checks if a field is different from another field value (strict comparison)
                case 'different_strict':
                case 'differentstrict':
                    if (!isset($rule[1])) throw new Exception('Validator: Missing parameter for "different_strict" rule');
                    if (isset($this->context[$rule[1]]) && $this->context[$rule[1]] === $data) $result[] = 'different_strict';
                    break;

                // Fallback to custom rules
                default:
                    if (!self::callCustomRule($rule[0], $data, $rule[1] ?? null)) $result[] = $rule[0];
                    break;
            }

            // Stop on bail
            if ($bail && !empty($result)) break;
        }

        // Stores and returns the result
        $this->errors = $result;
        return empty($result) ? true : false;
    }

    /**
     * Calls a custom rule from the Validator instance or from a callable.
     * @param string $rule Custom rule name or callable (e.g. `MyValidator::validate`).
     * @param mixed $data Data to be validated.
     * @param string|null $params (Optional) Optional parameters to pass into the validation method.
     * @return boolean Returns the validation result.
     */
    private static function callCustomRule(string $rule, $data, ?string $params = null)
    {
        $callback = self::$custom[$rule] ?? null;
        if (is_null($callback)) {
            foreach (self::$custom as $name => $item) {
                if (mb_strtolower($name) === mb_strtolower($rule)) {
                    $callback = $item;
                    break;
                }
            }
        }
        if (is_null($callback)) $callback = $rule;
        if (!is_callable($callback)) throw new Exception('Validator: Rule "' . $rule . '" does not exist');
        return call_user_func_array($callback, [$data, $params]);
    }

    /**
     * Extracts values from a multi-dimensional array using dot notation with wildcards.
     * @param array $data Source array to extract the values from.
     * @param string $path Dot notation path with optional wildcards.
     * @return array Returns an associative array with full dot paths as keys and the corresponding extracted values.
     */
    private function extractWildcardValues(array $data, string $path): array
    {
        $segments = explode('.', $path);
        $results = [];
        $this->collectWildcardValues($data, $segments, $results);
        return $results;
    }

    /**
     * Collects values from a multi-dimensional array by resolving wildcard segments.
     * @param mixed $data Current level of the array to traverse.
     * @param array $segments Remaining path segments to resolve.
     * @param array $results Reference to the array that stores matched keys and values.
     * @param array $currentPath (Optional) Current path segments resolved so far.
     */
    private function collectWildcardValues($data, array $segments, array &$results, array $currentPath = [])
    {
        // Converts Element data to array
        if (is_object($data) && is_callable([$data, 'toArray'])) $data = $data->toArray();
        if (!is_array($data)) return;

        // Gets the next segment
        $segment = array_shift($segments);

        // Checks for wildcard segment
        if ($segment === '*') {
            // Loops through the data to get values
            foreach ($data as $index => $item) {
                // Creates the path
                $newPath = array_merge($currentPath, [$index]);

                // If last segment, store the value directly
                if (empty($segments)) {
                    $results[implode('.', $newPath)] = $item;
                    continue;
                }

                // Get the next segments
                $this->collectWildcardValues($item, $segments, $results, $newPath);
            }

            return;
        }

        // Gets the next value
        $newPath = array_merge($currentPath, [$segment]);

        // Checks if the value exists
        if (isset($data[$segment])) {
            // If last segment, store the value directly
            if (empty($segments)) {
                $results[implode('.', $newPath)] = $data[$segment];
                return;
            }

            // Get the next segments
            $this->collectWildcardValues($data[$segment], $segments, $results, $newPath);
        } else {
            // If last segment, store null
            if (empty($segments)) {
                $results[implode('.', $newPath)] = null;
                return;
            }

            // Get the next segments
            $this->collectWildcardValues([], $segments, $results, $newPath);
        }
    }

    /**
     * Validates if a record exists in the database.
     * @param mixed $data Data to be validated.
     * @param string $params Rule parameters.
     * @return bool Returns true if data exists, false otherwise.
     */
    private function checkDatabaseExists($data, string $params)
    {
        // Gets the parameters
        $params = explode(',', $params, 2);

        // Checks if is a model
        if (Util::startsWith($params[0], 'Glowie\Models\\')) {
            $model = $params[0];
            if (!class_exists($model)) throw new Exception("Validator: Model \"$model\" does not exist");

            // Find the item by the field name or primary key
            $model = new $model;
            $primary = $model->getPrimaryName();
            return $model->where($params[1] ?? $primary, $data)->exists();
        }

        // Checks for connection definition
        $info = explode('.', $params[0], 2);

        if (count($info) === 2) {
            $connection = $info[0];
            $table = $info[1];
        } else {
            $connection = 'default';
            $table = $info[0];
        }

        // Create the table connection and find the item
        $db = new Kraken($table, $connection);
        return $db->where($params[1] ?? 'id', $data)->exists();
    }

    /**
     * Checks a file against a list of mime types.
     * @param string $filename Filename to get the mime type from.
     * @param array $mimes Array of mime types to check. Accepts wildcards.
     */
    private function checkMimes(string $filename, array $mimes)
    {
        // Sanitize mime type
        $mime = @mime_content_type($filename);
        if (!$mime) return false;
        $mime = trim(mb_strtolower($mime));

        // Check for exact match
        $mimes = array_map(fn($m) => trim(mb_strtolower($m)), $mimes);
        if (in_array($mime, $mimes)) return true;

        // Check for wildcard mimes
        foreach ($mimes as $item) {
            if (!Util::stringContains($item, '*')) continue;
            $regex = '/^' . str_replace('\*', '.*', preg_quote($item, '/')) . '$/i';
            if (preg_match($regex, $mime)) return true;
        }

        // Return false on unmatched mime
        return false;
    }
}
