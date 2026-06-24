<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

/*
Query::Select('table', '*')
	->where('active', true)
	->where('age', '>', 18)
	-with('posts', 'profile')
	->order('name')
	->page(1,20);
*/

final class Query implements \Stringable
{
	private string $type; // SELECT, INSERT, UPDATE, DELETE
	private string $table;

	private array $columns = []; //SELECT, INSERT
	private array $values = []; //INSERT
	private array $set = []; //UPDATE

	private array $joins = [];
	private array $wheres = [];
	private array $groups = [];
	private array $havings = [];
	private array $orders = [];

	private int $limit = 0;
	private int $offset = 0;

	private function __construct() {} //only static methods is allowed as entry point

//main methods

	public static function Select(string $table, string $column = '*', string ...$columns): self
	{
		$instance = new self();
		$instance->type = 'SELECT';
		$instance->table = $table;
		$instance->columns = [$column, ...$columns];
		return $instance;
	}

	public static function Insert(string $table, string $column, string ...$columns): self
	{
		$instance = new self(); 
		$instance->type = 'INSERT';
		$instance->table = $table;
		$instance->columns = [$column, ...$columns];
		return $instance;
	}

	public static function Update(string $table): self
	{
		$instance = new self();
		$instance->type = 'UPDATE';
		$instance->table = $table;
		return $instance;
	}

	public static function Delete(string $table): self
	{
		$instance = new self();
		$instance->type = 'DELETE';
		$instance->table = $table;
		return $instance;
	}

//helpers
	private function column_escape(string $column): string //wrap to `xx`.`yy`.*
	{
		return implode('.', array_map(fn($part) => ($part = trim($part)) === '*' ? '*' : "`{$part}`", explode('.', $column)));
	}

	private function condition(string $column, string $operator, mixed ...$values): string
	{
		$column = self::column_escape($column);
		$operator = strtoupper(trim($operator));
		$value = $values[0] ?? null;

		// NULL handling
		if ($value === null) {
			$operator = match ($operator) {
				'=', 'IS' => 'IS',
				'!=', '<>', 'IS NOT' => 'IS NOT',
				default => throw new \InvalidArgumentException("Operator '{$operator}' is not compatible with NULL"),
			};
			return "{$column} {$operator} NULL";
		}

		// BETWEEN / NOT BETWEEN
		if (in_array($operator, ['BETWEEN', 'NOT BETWEEN'], true)) {
			if (count($values) !== 2) throw new \InvalidArgumentException("Operator '{$operator}' requires exactly 2 values");
			return "{$column} {$operator} " . MySQL::Convert($values[0]) . " AND " . MySQL::Convert($values[1]);
		}

		// IN / NOT IN
		if (in_array($operator, ['IN', 'NOT IN'], true)) {
			if (count($values) === 0) throw new \InvalidArgumentException("Operator '{$operator}' requires at least 1 value");
			$list = MySQL::Serialize($values);
			return "{$column} {$operator} ({$list})";
		}

		static $operators = ['=', '!=', '<>', '<', '>', '<=', '>=', 'LIKE', 'NOT LIKE'];
		if (!in_array($operator, $operators, true)) throw new \InvalidArgumentException("Invalid operator: '{$operator}'");
		if (count($values) !== 1) throw new \InvalidArgumentException("Operator '{$operator}' requires exactly 1 value");
		return "{$column} {$operator} " . MySQL::Convert($value);
	}

//build methods

	public function values(array $data): self
	{
		if ($this->type !== 'INSERT') throw new \LogicException("The Data ​​property is intended only for the INSERT query.");

		$this->values[] = '(' . MySQL::Serialize($data) . ')'; ///ROW()

		return $this;
	}

	public function set(array $data): self
	{
		if ($this->type !== 'UPDATE') throw new \LogicException("The Data ​​property is intended only for the UPDATE query.");

		$this->set[] = MySQL::Serialize($data);

		return $this;
	}

	public function join(string $joinTable, string $column, string $operator = '=', string $joinColumn = 'id'): self
	{
		$joinTable = self::column_escape($joinTable);
		$joinColumn = self::column_escape($joinColumn);
		$table = self::column_escape($this->table);
		$column = self::column_escape($column);
		return $this->join_raw("JOIN {$joinTable} ON {$joinTable}.{$joinColumn} {$operator} {$table}.{$column}");
	}

	public function join_left(string $joinTable, string $column, string $operator = '=', string $joinColumn = 'id'): self
	{
		$joinTable = self::column_escape($joinTable);
		$joinColumn = self::column_escape($joinColumn);
		$table = self::column_escape($this->table);
		$column = self::column_escape($column);
		return $this->join_raw("LEFT JOIN {$joinTable} ON {$joinTable}.{$joinColumn} {$operator} {$table}.{$column}");
	}

	public function join_right(string $joinTable, string $column, string $operator = '=', string $joinColumn = 'id'): self
	{
		$joinTable = self::column_escape($joinTable);
		$joinColumn = self::column_escape($joinColumn);
		$table = self::column_escape($this->table);
		$column = self::column_escape($column);
		return $this->join_raw("RIGHT JOIN {$joinTable} ON {$joinTable}.{$joinColumn} {$operator} {$table}.{$column}");
	}

	public function join_inner(string $joinTable, string $column, string $operator = '=', string $joinColumn = 'id'): self
	{
		$joinTable = self::column_escape($joinTable);
		$joinColumn = self::column_escape($joinColumn);
		$table = self::column_escape($this->table);
		$column = self::column_escape($column);
		return $this->join_raw("INNER JOIN {$joinTable} ON {$joinTable}.{$joinColumn} {$operator} {$table}.{$column}");
	}

	public function join_full(string $joinTable, string $column, string $operator = '=', string $joinColumn = 'id'): self
	{
		$joinTable = self::column_escape($joinTable);
		$joinColumn = self::column_escape($joinColumn);
		$table = self::column_escape($this->table);
		$column = self::column_escape($column);
		return $this->join_raw("FULL OUTER JOIN {$joinTable} ON {$joinTable}.{$joinColumn} {$operator} {$table}.{$column}");
	}

	public function join_raw(string $sql): self
	{
		if ($this->type !== 'SELECT') throw new \LogicException("The JOIN ​​clause is intended only for the SELECT query.");

		$this->joins[] = $sql;
		return $this;
	}

	public function where(string $column, mixed $operator_or_value, mixed ...$value): self
	{
		if ($this->type === 'INSERT') throw new \LogicException("The WHERE ​​clause is NOT intended for the INSERT query.");

		$this->wheres[] = count($value) > 0
			? $this->condition($column, $operator_or_value, ...$value) //more than 2 params
			: $this->condition($column, '=', $operator_or_value); //only 2 params

		return $this;
	}

	public function where_raw(string $sql): self
	{
		if ($this->type === 'INSERT') throw new \LogicException("The WHERE ​​clause is NOT intended for the INSERT query.");

		$this->wheres[] = $sql;
		return $this;
	}

	public function group(string ...$columns): self
	{
		if ($this->type !== 'SELECT') throw new \LogicException("The GROUP BY ​​clause is intended only for the SELECT query.");

		$this->groups = array_merge($this->groups, array_map([$this, 'column_escape'], $columns));
		return $this;
	}

	public function having(string $column, mixed $operator_or_value, mixed ...$value): self
	{
		if ($this->type !== 'SELECT') throw new \LogicException("The HAVING ​​clause is intended only for the SELECT query.");

		$this->havings[] = count($value) > 0
			? $this->condition($column, $operator_or_value, ...$value) //more than 2 params
			: $this->condition($column, '=', $operator_or_value); //only 2 params

		return $this;
	}

	public function having_raw(string $sql): self
	{
		$this->havings[] = $sql;
		return $this;
	}

	public function order(string $column, bool $asc = true): self
	{
		if ($this->type !== 'SELECT') throw new \LogicException("The ORDER BY ​​clause is intended only for the SELECT query.");

		$this->orders[] = self::column_escape($column) . ($asc ? ' ASC' : ' DESC');
		return $this;
	}

	public function limit(int $limit = 1): self
	{
		$this->limit = max(0, $limit);
		return $this;
	}

	public function offset(int $offset = 0): self
	{
		if ($this->type !== 'SELECT') throw new \LogicException("The OFFSET ​​clause is intended only for the SELECT query.");

		$this->offset = max(0, $offset);
		return $this;
	}

	public function page(int $page = 1, int $limit = 0): self
	{
		if ($this->type !== 'SELECT') throw new \LogicException("The Page property is intended only for the SELECT query.");

		if($limit > 0) $this->limit = $limit;
		if ($this->limit === 0) throw new \LogicException("The Page property requires limit to be set first.");

		$this->offset = (max(1, $page) - 1) * $this->limit;
		return $this;
	}

//output

	public function __toString(): string
	{
		$columns = empty($this->columns) ? '' : implode(', ', $this->columns); //COLUMNS
		$values = empty($this->values) ? '' : implode(", \n", $this->values); //VALUES
		$set = empty($this->set) ? '' : implode(", \n", $this->set); //SET

		$join = empty($this->joins) ? '' : ' ' . implode(" \n", $this->joins); //JOINS
		$where = empty($this->wheres) ? '' : " WHERE " . implode(" AND \n", $this->wheres); //WHERE
		$group = empty($this->groups) ? '' : " GROUP BY " . implode(', ', $this->groups); //GROUP BY
		$having = empty($this->havings) ? '' : " HAVING " . implode(" AND \n", $this->havings); //HAVING (filter the results of a GROUP BY)
		$order = empty($this->orders) ? '' : " ORDER BY " . implode(', ', $this->orders); //ORDER BY

		$limit = $this->limit > 0 ? " LIMIT {$this->limit}" : ''; //LIMIT
		$offset = $this->offset > 0 ? " OFFSET {$this->offset}" : ''; //OFFSET

		return match ($this->type) {
			'SELECT' => "SELECT {$columns} FROM {$this->table}\n" . $join . $where . $group . $having . $order . $limit . $offset, //$columns not escaped because *,COUNT(*), ...
			'INSERT' => "INSERT INTO {$this->table} ({$columns}) VALUES {$values}", //VALUES ROW(1,2), ROW(3,4), ROW(5,6);
			'UPDATE' => "UPDATE {$this->table} SET {$set}\n" . $where . $limit, //SET `xx`='y', `zz`=NULL
			'DELETE' => "DELETE FROM {$this->table}" . $where . $limit, //use WHERE ​​clause is strongly recommended for UPDATE and DELETE !!!
			default  => throw new InvalidArgumentException('Query type error!'),
		};
	}

//free

	public function clear(): self //clear data
	{
		$this->values = [];
		$this->set = [];
		return $this;
	}

	public function reset(): self //clear all
	{
		$this->columns = [];
		$this->joins = [];
		$this->wheres = [];
		$this->groups = [];
		$this->havings = [];
		$this->orders = [];
		$this->limit  = 0;
		$this->offset = 0;

		return $this->clear();
	}
}
