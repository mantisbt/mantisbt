<?php
# MantisBT - A PHP based bugtracking system

# MantisBT is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 2 of the License, or
# (at your option) any later version.
#
# MantisBT is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with MantisBT.  If not, see <http://www.gnu.org/licenses/>.

require_api( 'project_api.php' );

use Mantis\Exceptions\ClientException;
use Mantis\Exceptions\ServiceException;

/**
 * A base class for intent based commands that can accomplish a task.
 * Such commands will be used from web ui action pages, REST API, SOAP API, etc.
 * This provides consistency across such callers while being agnostic of the
 * caller.
 *
 * The command pattern will build on top of model, APIs, configurations, and
 * authorization.
 */
abstract class Command
{
	/**
	 * This is the data for the command.  Modelled after the REST
	 * it has the following sub-arrays:
	 * 'query' - an array of url and query string parameters.
	 * 'payload' - the payload
	 * 'options' - options specified by the internal codebase and not
	 *             as part of the request.
	 *
	 * @var array The input data for the command.
	 */
	protected $data;

	/**
	 * The url and query string parameters, modelled after REST.
	 *
	 * Bound by reference to $this->data['query'], so that changes made via
	 * either one are seen by the other.
	 *
	 * @var array
	 */
	protected $query = [];

	/**
	 * The request payload, modelled after REST.
	 *
	 * Bound by reference to $this->data['payload'], so that changes made via
	 * either one are seen by the other.
	 *
	 * @var array
	 */
	protected $payload = [];

	/**
	 * Options specified by the internal codebase, not part of the request.
	 *
	 * Bound by reference to $this->data['options'], so that changes made via
	 * either one are seen by the other.
	 *
	 * @var array
	 */
	protected $options = [];

	/**
	 * Stack of project overrides saved by project_push_current(), to be
	 * restored by project_pop_current().
	 *
	 * @var array
	 */
	private $project_overrides_stack = [];

	/**
	 * The project that validate(), run via wrapped_validate(), left pushed,
	 * for wrapped_process() to push again for process(); null if none.
	 *
	 * @var int|null
	 */
	private $wrapped_project_id = null;

	/**
	 * Command constructor taking in all required data to execute the command.
	 *
	 * @param array $p_data The command data, with the following optional
	 *                      sub-arrays: 'query', 'payload' and 'options'.
	 *                      Missing or null sub-arrays default to empty arrays.
	 */
	function __construct( array $p_data ) {
		$this->data = $p_data;
		$this->init_data_sections();
	}

	/**
	 * Make sure that provided data is valid and update data with default
	 * value that are missing.
	 *
	 * @return void
	 */
	abstract protected function validate();

	/**
	 * The core execution of the command (e.g. assigning an issue) with no knowledge
	 * about side effects of such execution, e.g. an email will be sent via a post processor.
	 *
	 * @return array The results of the command processing that goes into $executionResults
	 */
	abstract protected function process();

	/**
	 * Gets the value of the option or default.
	 *
	 * @param string $p_name The option name.
	 * @param mixed  $p_default The default value.
	 *
	 * @return mixed The option value or its default.
	 */
	public function option( $p_name, $p_default = null ) {
		if( isset( $this->options[$p_name] ) ) {
			return $this->options[$p_name];
		}

		return $p_default;
	}

	/**
	 * Gets the value of a payload field or its default.
	 *
	 * @param string $p_name The field name.
	 * @param mixed  $p_default The default value.
	 *
	 * @return mixed The payload field value or its default.
	 */
	public function payload( $p_name, $p_default = null ) {
		if( isset( $this->payload[$p_name] ) ) {
			return $this->payload[$p_name];
		}

		return $p_default;
	}

	/**
	 * Gets the value of a query field or its default.
	 *
	 * @param string $p_name The field name.
	 * @param mixed $p_default The default value.
	 *
	 * @return mixed The field value or its default.
	 */
	public function query( $p_name, $p_default = null ) {
		if( isset( $this->query[$p_name] ) ) {
			return $this->query[$p_name];
		}

		return $p_default;
	}

	/**
	 * Checks if an option is specified, even if its value is empty, 0 or null.
	 *
	 * @param string $p_key The option name.
	 *
	 * @return bool true if the option is specified, false otherwise.
	 */
	public function option_key_exists( $p_key ) {
		return self::key_exists( $this->options, $p_key );
	}

	/**
	 * Checks if a payload field is specified, even if its value is empty, 0 or null.
	 * Useful to distinguish a field explicitly set to null from a field not provided.
	 *
	 * @param string $p_key The field name.
	 *
	 * @return bool true if the field is specified, false otherwise.
	 */
	public function payload_key_exists( $p_key ) {
		return self::key_exists( $this->payload, $p_key );
	}

	/**
	 * Checks if a query field is specified, even if its value is empty, 0 or null.
	 *
	 * @param string $p_key The field name.
	 *
	 * @return bool true if the field is specified, false otherwise.
	 */
	public function query_key_exists( $p_key ) {
		return self::key_exists( $this->query, $p_key );
	}

	/**
	 * Gets a configuration value for the project pushed via
	 * project_push_current().
	 *
	 * User specific configuration values are ignored (NO_USER), so that
	 * thresholds and other settings used by commands are the project's,
	 * whoever the current user is. Use config_get() directly when a user
	 * specific value is needed.
	 *
	 * To get a configuration value for another project, use config_get()
	 * directly with that project id, also passing NO_USER for consistency.
	 *
	 * @param string $p_config The configuration option name.
	 *
	 * @return mixed The configuration value.
	 * @throws ServiceException If no project was pushed.
	 */
	protected function project_config_get( $p_config ) {
		if( empty( $this->project_overrides_stack ) ) {
			throw new ServiceException(
				"No project pushed to get config '$p_config'",
				ERROR_GENERIC );
		}

		# A null project uses the project override, which is the pushed project
		return config_get( $p_config, /* default */ null, NO_USER, /* project */ null );
	}

	/**
	 * Sets the current project via project_override(), saving the previous
	 * override so it can be restored by project_pop_current().
	 *
	 * Unlike helper_set_current_project(), this does not change the user's
	 * selected project (cookie), it only affects the current request.
	 *
	 * Projects still pushed when execute() completes, or throws, are popped
	 * automatically, so the project override is always restored.
	 *
	 * @param int $p_project_id The project id to make current.
	 *
	 * @return int|null The previous project override, or null if none was set.
	 */
	protected function project_push_current( $p_project_id ) {
		$t_previous = project_override( $p_project_id );
		$this->project_overrides_stack[] = $t_previous;

		return $t_previous;
	}

	/**
	 * Restores the project override saved by the last project_push_current()
	 * call, via project_override(). Does nothing if nothing was pushed.
	 *
	 * @return int|null The project override after the pop, which is the
	 *                  restored one, or the unchanged current one if
	 *                  nothing was pushed; null if no override is set.
	 */
	protected function project_pop_current() {
		if( empty( $this->project_overrides_stack ) ) {
			return project_override_get();
		}

		$t_project_id = array_pop( $this->project_overrides_stack );
		project_override( $t_project_id );

		return $t_project_id;
	}

	/**
	 * Execute the command.  This may throw a CommandException is execution is
	 * interrupted. The command is expected to trigger events that are handled
	 * by plugins as part of execution.
	 *
	 * @return array Execution result
	 * @throws ClientException
	 */
	public function execute() {
		# For now, all commands require user to be authenticated
		auth_ensure_user_authenticated();

		# Sub-classes may override the constructor without calling the parent one
		$this->init_data_sections();

		try {
			$this->validate();
			return $this->process();
		} finally {
			$this->project_pop_all();
		}
	}

	/**
	 * Validates the command without processing it.
	 *
	 * This method should be used in two cases:
	 * - By a command that wraps another command, from the wrapping command's
	 *   validate() method.
	 * - By a caller that needs to confirm with the user after validation and
	 *   before processing, e.g. an action page that validates the request,
	 *   shows a confirmation, then calls execute() or wrapped_process().
	 *
	 * It calls this command's validate() and then, even if validation throws,
	 * pops all projects it pushed via project_push_current(), so the caller's
	 * project override is restored. If validation succeeds, the project that
	 * was current when validate() completed is remembered, and
	 * wrapped_process() makes it current again for process(), as execute()
	 * would.
	 *
	 * Unlike execute(), it does not check that the user is authenticated:
	 * the wrapping command's execute(), or the calling page, takes care of that.
	 *
	 * @return void
	 * @throws ClientException
	 */
	public function wrapped_validate() {
		$this->wrapped_project_id = null;
		$this->init_data_sections();

		try {
			$this->validate();

			if( !empty( $this->project_overrides_stack ) ) {
				$this->wrapped_project_id = project_override_get();
			}
		} finally {
			$this->project_pop_all();
		}
	}

	/**
	 * Processes the command after it was validated by wrapped_validate().
	 *
	 * This method should be used in two cases:
	 * - By a command that wraps another command, from the wrapping command's
	 *   process() method, after calling wrapped_validate() from its
	 *   validate() method.
	 * - By a caller that confirmed with the user after calling
	 *   wrapped_validate(), e.g. an action page that validates the request,
	 *   shows a confirmation, then processes it.
	 *
	 * If validate() left a project pushed, that project is pushed again, so
	 * that process() runs in the same project context as with execute(),
	 * including project_config_get(). After process() completes, or throws,
	 * all pushed projects are popped, so the caller's project override is
	 * restored.
	 *
	 * Unlike execute(), it does not check that the user is authenticated:
	 * the wrapping command's execute(), or the calling page, takes care of that.
	 *
	 * @return array The results of the command processing.
	 * @throws ClientException
	 */
	public function wrapped_process() {
		try {
			if( $this->wrapped_project_id !== null ) {
				$this->project_push_current( $this->wrapped_project_id );
			}

			return $this->process();
		} finally {
			$this->project_pop_all();
		}
	}

	/**
	 * Pops all projects pushed by project_push_current(), restoring the
	 * project override from before the first push via project_override().
	 * Does nothing if nothing was pushed.
	 *
	 * @return void
	 */
	private function project_pop_all() {
		if( empty( $this->project_overrides_stack ) ) {
			return;
		}

		project_override( $this->project_overrides_stack[0] );
		$this->project_overrides_stack = [];
	}

	/**
	 * Makes sure the query, payload and options sections of the command
	 * data are set to the supplied value, or an empty array if missing or
	 * null, and binds the $query, $payload and $options fields by reference
	 * to them.
	 *
	 * Called again by execute() and wrapped_validate(), for sub-classes
	 * that override the constructor without calling the parent one, or that
	 * replace $this->data after construction.
	 *
	 * @return void
	 */
	private function init_data_sections() {
		if( !is_array( $this->data ) ) {
			$this->data = [];
		}

		foreach( [ 'query', 'payload', 'options' ] as $t_section ) {
			if( !isset( $this->data[$t_section] ) ) {
				$this->data[$t_section] = [];
			}
		}

		$this->query = &$this->data['query'];
		$this->payload = &$this->data['payload'];
		$this->options = &$this->data['options'];
	}

	/**
	 * Checks if a key exists in a section of the command data.
	 *
	 * @param mixed  $p_section The section: query, payload or options.
	 * @param string $p_key     The key name.
	 *
	 * @return bool true if the key exists, false otherwise.
	 */
	private static function key_exists( $p_section, $p_key ) {
		return is_array( $p_section ) && array_key_exists( $p_key, $p_section );
	}
}
