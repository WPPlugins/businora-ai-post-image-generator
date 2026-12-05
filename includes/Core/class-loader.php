<?php
/**
 * Collects and registers all WordPress actions and filters.
 *
 * @package Businora\ImageGenerator\Core
 */

namespace Businora\ImageGenerator\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hook loader.
 *
 * Maintains lists of actions and filters and registers them with WordPress
 * in a single call to run(). This decouples hook registration from hook
 * execution and keeps the bootstrap clean.
 */
class Loader {

	/**
	 * Collected action hooks.
	 *
	 * @var array<int, array{hook: string, callback: callable, priority: int, accepted_args: int}>
	 */
	private array $actions = [];

	/**
	 * Collected filter hooks.
	 *
	 * @var array<int, array{hook: string, callback: callable, priority: int, accepted_args: int}>
	 */
	private array $filters = [];

	/**
	 * Adds an action hook to the collection.
	 *
	 * Accepts either:
	 *   - A plain callable: add_action( 'hook', $callable )
	 *   - An object + method: add_action( 'hook', $object, 'method_name' )
	 *
	 * @param string          $hook          The name of the WordPress action.
	 * @param callable|object $callback      Callable or object instance.
	 * @param string          $method        Method name when $callback is an object.
	 * @param int             $priority      Hook priority.
	 * @param int             $accepted_args Number of arguments the callback accepts.
	 */
	public function add_action(
		string $hook,
		callable|object $callback,
		string $method = '',
		int $priority = 10,
		int $accepted_args = 1
	): void {
		$this->actions[] = $this->build( $hook, $callback, $method, $priority, $accepted_args );
	}

	/**
	 * Adds a filter hook to the collection.
	 *
	 * @param string          $hook          The name of the WordPress filter.
	 * @param callable|object $callback      Callable or object instance.
	 * @param string          $method        Method name when $callback is an object.
	 * @param int             $priority      Hook priority.
	 * @param int             $accepted_args Number of arguments the callback accepts.
	 */
	public function add_filter(
		string $hook,
		callable|object $callback,
		string $method = '',
		int $priority = 10,
		int $accepted_args = 1
	): void {
		$this->filters[] = $this->build( $hook, $callback, $method, $priority, $accepted_args );
	}

	/**
	 * Registers all collected hooks with WordPress.
	 *
	 * Called once by Plugin::run() after all hooks have been collected.
	 */
	public function run(): void {
		foreach ( $this->filters as $filter ) {
			add_filter(
				$filter['hook'],
				$filter['callback'],
				$filter['priority'],
				$filter['accepted_args']
			);
		}

		foreach ( $this->actions as $action ) {
			add_action(
				$action['hook'],
				$action['callback'],
				$action['priority'],
				$action['accepted_args']
			);
		}
	}

	/**
	 * Builds a normalised hook entry.
	 *
	 * @param string          $hook          Hook name.
	 * @param callable|object $callback      Callable or object.
	 * @param string          $method        Method name (when $callback is an object).
	 * @param int             $priority      Priority.
	 * @param int             $accepted_args Accepted args.
	 *
	 * @return array{hook: string, callback: callable, priority: int, accepted_args: int}
	 */
	private function build(
		string $hook,
		callable|object $callback,
		string $method,
		int $priority,
		int $accepted_args
	): array {
		$resolved_callback = ( $method && is_object( $callback ) )
			? [ $callback, $method ]
			: $callback;

		return [
			'hook'          => $hook,
			'callback'      => $resolved_callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		];
	}
}
