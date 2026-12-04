<?php

namespace Glowie\Core\Traits;

use Glowie\Core\Collection;
use Glowie\Core\Element;
use Glowie\Core\Tools\Validator;
use Util;

/**
 * Generic safe object trait for Glowie application.
 * @category Resource
 * @package glowieframework/glowie-core
 * @author Glowie
 * @copyright Copyright (c) Glowie
 * @license MIT
 * @link https://glowie.gabrielsilva.dev.br
 * @see https://glowie.gabrielsilva.dev.br/docs/latest/forms-and-data/element
 */
trait ElementTrait
{

    /**
     * Element data.
     * @var array
     */
    private $__data = [];

    /**
     * Validator instance.
     * @var Validator
     */
    private $__validator;

    /**
     * Constructs the Element trait data.
     * @param array $data (Optional) An associative array with the initial data to parse.
     * @param bool $recursive (Optional) True if the data must be parsed recursively.
     */
    private function __constructTrait(array $data = [], bool $recursive = false)
    {
        // Checks if data is empty
        if (empty($data)) return;

        // Parses the data non-recursively
        if (!$recursive) {
            $this->__data = $data;
            return;
        }

        // Parses the data recursively
        $parse = function ($value) use (&$parse) {
            if (Util::isAssociativeArray($value)) {
                return element($value, true);
            } else if (is_array($value)) {
                return array_map($parse, $value);
            } else {
                return $value;
            }
        };

        foreach ($data as $key => $value) {
            $this->__data[$key] = $parse($value);
        }
    }

    /**
     * Gets the value associated to a key in the Element data.
     * @param string $key Key to get value.
     * @return mixed Returns the value if exists or null if there is none.
     */
    public function __get(string $key)
    {
        return $this->get($key);
    }

    /**
     * Gets the value associated to a key in the Element data.
     * @param string $key Key to get value (accepts dot notation keys).
     * @param mixed $default (Optional) Default value to return if the key does not exist.
     * @return mixed Returns the value if exists or the default if not.
     */
    public function get(string $key, $default = null)
    {
        return Util::recursiveGet($this->__data, $key, $default);
    }

    /**
     * Sets the value for a key in the Element data.
     * @param string $key Key to set value.
     * @param mixed $value Value to set.
     */
    public function __set(string $key, $value)
    {
        $this->set($key, $value, true);
    }

    /**
     * Sets the value for a key in the Element data.
     * @param string|array $key Key to set value (accepts dot notation keys). You can also pass an associative array\
     * of values to set at once and they will be merged into the Element data.
     * @param mixed $value (Optional) Value to set.
     * @param bool $ignoreDot (Optional) Ignore dot notation keys.
     * @return Element Current Element instance for nested calls.
     */
    public function set($key, $value = null, bool $ignoreDot = false)
    {
        if (is_array($key)) {
            $this->__data = array_merge($this->__data, $key);
        } else {
            if ($ignoreDot) {
                $this->__data[$key] = $value;
            } else {
                Util::arraySet($this->__data, $key, $value);
            }
        }
        return $this;
    }

    /**
     * Removes the associated key value from the Element data.
     * @param string $key Key to delete value.
     */
    public function __unset(string $key)
    {
        $this->remove($key);
    }

    /**
     * Removes the associated key value from the Element data.
     * @param string|string[] $key Key to delete value (accepts dot notation keys). You can also use an array of keys to remove.
     * @param bool $ignoreDot (Optional) Ignore dot notation keys.
     * @return Element Current Element instance for nested calls.
     */
    public function remove($key, bool $ignoreDot = false)
    {
        if (is_array($key)) {
            foreach ((array)$key as $item) $this->remove($item, $ignoreDot);
        } else {
            if (!$ignoreDot) {
                Util::arrayDelete($this->__data, $key);
            } else {
                unset($this->__data[$key]);
            }
        }
        return $this;
    }

    /**
     * Removes all Element data, except the one that matches the specified key.
     * @param string|string[] $key Key to keep. You can also use an array of keys to keep.
     * @return Element Current Element instance for nested calls.
     */
    public function only($key)
    {
        $this->__data = array_intersect_key($this->__data, array_flip((array)$key));
        return $this;
    }

    /**
     * Checks if any value has been associated to a key in the Element data.
     * @param string $key Key to check.
     * @return bool Returns true or false.
     */
    public function __isset(string $key)
    {
        return $this->has($key);
    }

    /**
     * Checks if any value has been associated to a key in the Element data.
     * @param string|string[] $key Key to check (accepts dot notation keys). You can also use an array of keys.
     * @return bool Returns true or false.
     */
    public function has($key)
    {
        $result = false;
        foreach ((array)$key as $item) {
            if ($result) break;
            $result = Util::recursiveGet($this->__data, $item) !== null;
        }
        return $result;
    }

    /**
     * Gets the keys of the Element data.
     * @return array Returns an array with the Element keys.
     */
    public function keys()
    {
        return array_keys($this->__data);
    }

    /**
     * Checks if any key value is missing in the Element data.
     * @param string|string[] $key Key to check (accepts dot notation keys). You can also use an array of keys.
     * @return bool Returns true or false.
     */
    public function missing($key)
    {
        $result = false;
        foreach ((array)$key as $item) {
            if ($result) break;
            $result = Util::recursiveGet($this->__data, $item) === null;
        }
        return $result;
    }

    /**
     * Deletes all data from the current Element.
     * @return Element Current Element instance for nested calls.
     */
    public function flush()
    {
        $this->__data = [];
        return $this;
    }

    /**
     * Gets the Element data as an associative array.
     * @return array The resulting array.
     */
    public function toArray()
    {
        return $this->__data;
    }

    /**
     * Gets the Element data as a Collection.
     * @return Collection The resulting Collection instance.
     */
    public function toCollection()
    {
        return collect($this->__data);
    }

    /**
     * Returns the serializable JSON data for the Element.
     * @return array Element data as an associative array.
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Gets the Element data as JSON.
     * @param int $flags (Optional) JSON encoding flags (same as in `json_encode()` function).
     * @param int $depth (Optional) JSON encoding maximum depth (same as in `json_encode()` function).
     * @return string The resulting JSON string.
     */
    public function toJson(int $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, int $depth = 512)
    {
        return empty($this->__data) ? '{}' : json_encode($this->__data, $flags, $depth);
    }

    /**
     * Dumps the Element data.
     */
    public function dump()
    {
        dd($this);
    }

    /**
     * Validates the Element data using unique validation rules for each one of the fields.
     * @param array $rules Associative array with validation rules for each field.
     * @param bool $bail (Optional) Stop validation of each field after first failure found.
     * @param bool $bailAll (Optional) Stop validation of all fields after first failure found.
     * @param array $customMessages (Optional) An associative array with the custom validation error messages.
     * @return bool Returns true if all rules passed for all fields, false otherwise.
     */
    public function validate(array $rules, bool $bail = true, bool $bailAll = true, array $customMessages = [])
    {
        return $this->getValidator()->validateFields($this->toArray(), $rules, $bail, $bailAll, $customMessages);
    }

    /**
     * Validates the Element data using the same rules for all values.
     * @param string|array $rules Validation rules for the data. Can be a single rule or an array of rules.
     * @param bool $bail (Optional) Stop validation of each value after first failure found.
     * @param bool $bailAll (Optional) Stop validation of all values after first failure found.
     * @return bool Returns true if all rules passed for all values, false otherwise.
     */
    public function validateAll($rules, bool $bail = true, bool $bailAll = true)
    {
        return $this->getValidator()->validateMultiple($this->toArray(), $rules, $bail, $bailAll);
    }

    /**
     * Gets the Validator instance associated with the Element.
     * @return Validator The validator instance.
     */
    public function getValidator()
    {
        if (!$this->__validator) $this->__validator = new Validator();
        return $this->__validator;
    }

    /**
     * Gets the Element data as a string (data will be serialized as JSON).
     * @return string The resulting JSON string.
     */
    public function __toString()
    {
        return $this->toJson();
    }

    /**
     * Element debugging information.
     */
    public function __debugInfo()
    {
        return $this->__data;
    }

    /**
     * Returns the quantity of keys in the Element.
     * @return int Element size.
     */
    public function count(): int
    {
        return count($this->__data);
    }

    /**
     * Checks if any value has been associated to a key in the Element data.
     * @param string|int $offset Key to check (accepts dot notation keys).
     * @return bool Returns true or false.
     */
    public function offsetExists($offset): bool
    {
        return $this->has($offset);
    }

    /**
     * Gets the value associated to a key in the Element data.
     * @param string|int $offset Key to get value (accepts dot notation keys).
     * @return mixed Returns the value if exists or null if not.
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->get($offset);
    }

    /**
     * Sets the value for a key in the Element data.
     * @param mixed $offset Key to set value (accepts dot notation keys).
     * @param mixed $value (Optional) Value to set.
     */
    public function offsetSet($offset, $value): void
    {
        $this->set($offset, $value);
    }

    /**
     * Removes the associated key value from the Element data.
     * @param mixed $offset Key to delete value.
     */
    public function offsetUnset($offset): void
    {
        $this->remove($offset);
    }

    /**
     * Returns the current property from the Element.
     * @return mixed Current property.
     */
    #[\ReturnTypeWillChange]
    public function current()
    {
        return current($this->__data);
    }

    /**
     * Returns the key of the current property from the Element.
     * @return mixed Current key.
     */
    #[\ReturnTypeWillChange]
    public function key()
    {
        return key($this->__data);
    }

    /**
     * Moves to the next property of the Element.
     */
    public function next(): void
    {
        next($this->__data);
    }

    /**
     * Goes back to the previous property of the Element.
     */
    public function rewind(): void
    {
        reset($this->__data);
    }

    /**
     * Checks if current property from the Element is valid.
     * @return bool True or false.
     */
    public function valid(): bool
    {
        return $this->key() !== null;
    }
}
