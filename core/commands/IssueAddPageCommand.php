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

require_api( 'access_api.php' );
require_api( 'authentication_api.php' );
require_api( 'bug_api.php' );
require_api( 'columns_api.php' );
require_api( 'config_api.php' );
require_api( 'constant_inc.php' );
require_api( 'custom_field_api.php' );
require_api( 'date_api.php' );
require_api( 'event_api.php' );
require_api( 'file_api.php' );
require_api( 'helper_api.php' );
require_api( 'prepare_api.php' );
require_api( 'print_api.php' );
require_api( 'profile_api.php' );
require_api( 'project_api.php' );
require_api( 'tag_api.php' );
require_api( 'version_api.php' );

use Mantis\Exceptions\ClientException;

/**
 * A command that returns the information needed to render the page for
 * reporting an issue, or for cloning an existing issue into a new one.
 *
 * It does not create the issue, see IssueAddCommand for that.
 *
 * Sample:
 * {
 *   "query": {
 *     "project_id": 1,
 *     "clone_issue_id": 1234,
 *     "summary": "Prefilled summary",
 *     "severity": 50
 *   }
 * }
 *
 * Query:
 * - project_id: The project to report the issue to. Required, unless
 *   clone_issue_id is specified.
 * - clone_issue_id: Optional. The issue to clone. The new issue is reported
 *   to the project of this issue, project_id and the prefill fields below
 *   are ignored, and the form is prefilled with the issue's values.
 * - Prefill fields, all optional, which replace the default value of a field
 *   when the issue is not cloned: build, platform, os, os_build,
 *   product_version, target_version, profile_id, handler_id, category_id,
 *   reproducibility, eta, severity, priority, summary, description,
 *   steps_to_reproduce, additional_info, view_state, due_date. The due_date
 *   is a unix timestamp, or an empty string for no due date.
 *
 * Result:
 * - project_id: The project the issue is reported to.
 * - project_changed: true if that project is not the current project of the
 *   user, as when cloning an issue of another project.
 * - show: Whether each field of the form is shown (bool).
 * - configs: Settings and lists needed to render the fields. The lists have
 *   the id and name of each entry, as in other APIs, and the label to
 *   display. They are category, reproducibility, eta, severity, priority,
 *   resolution, status, product_version, target_version, handler, monitors,
 *   profiles, platform, os, os_build and relationship_types. A list is
 *   present only if its field is shown. The platform, os and os_build lists
 *   are present if any of the three is shown and free text is not allowed.
 * - defaults: The initial value of each field, with the same names as the
 *   prefill fields, plus status, resolution, tag_string and, when cloning,
 *   relationship_type. The profile_id is the user's default profile if not
 *   specified, and the category_id is the only category if it is required
 *   and not specified. The due_date is formatted for display.
 */
class IssueAddPageCommand extends Command {
	/**
	 * The project the issue is reported to.
	 *
	 * @var int
	 */
	private $project_id;

	/**
	 * Whether the project differs from the current project of the user.
	 *
	 * @var bool
	 */
	private $project_changed = false;

	/**
	 * The id of the issue to clone, or 0 if not cloning.
	 *
	 * @var int
	 */
	private $clone_issue_id = 0;

	/**
	 * The id of the user reporting the issue.
	 *
	 * @var int
	 */
	private $user_id;

	/**
	 * Validate the data.
	 *
	 * @throws ClientException
	 */
	protected function validate(): void {
		$this->user_id = auth_get_current_user_id();

		$t_clone_issue_id = $this->query( 'clone_issue_id' );
		if( $t_clone_issue_id !== null ) {
			$this->clone_issue_id = helper_parse_issue_id( $t_clone_issue_id, 'clone_issue_id' );
			bug_ensure_exists( $this->clone_issue_id );

			# The issue is cloned into the project it belongs to.
			$this->project_id = (int)bug_get_field( $this->clone_issue_id, 'project_id' );
		} else {
			$this->project_id = helper_parse_project_id( $this->query( 'project_id' ), 'project_id' );
			if( !project_exists( $this->project_id ) ) {
				throw new ClientException(
					sprintf( "Project '%d' not found", $this->project_id ),
					ERROR_PROJECT_NOT_FOUND,
					array( $this->project_id ) );
			}
		}

		# Must be checked before the project is pushed as the current one.
		$this->project_changed = $this->project_id != helper_get_current_project();

		$this->project_push_current( $this->project_id );

		$t_report_threshold = $this->project_config_get( 'report_bug_threshold' );
		if( !access_has_project_level( $t_report_threshold, $this->project_id, $this->user_id ) ) {
			throw new ClientException(
				'User does not have access right to report issues',
				ERROR_ACCESS_DENIED );
		}

		if( $this->clone_issue_id ) {
			$t_view_threshold = $this->project_config_get( 'view_bug_threshold' );
			if( !access_has_bug_level( $t_view_threshold, $this->clone_issue_id, $this->user_id ) ) {
				throw new ClientException(
					sprintf( "Access denied for issue '%d'", $this->clone_issue_id ),
					ERROR_ACCESS_DENIED );
			}

			if( bug_is_readonly( $this->clone_issue_id ) ) {
				throw new ClientException(
					sprintf( "Master issue '%d' is read-only", $this->clone_issue_id ),
					ERROR_BUG_READ_ONLY_ACTION_DENIED,
					array( $this->clone_issue_id ) );
			}
		}
	}

	/**
	 * Process the command.
	 *
	 * @return array Command response
	 *
	 * @throws ClientException
	 */
	protected function process(): array {
		$t_fields = $this->project_config_get( 'bug_report_page_fields' );
		$t_fields = columns_filter_disabled( $t_fields );

		$t_show = $this->get_show( $t_fields );
		$t_defaults = $this->get_defaults( $t_show );
		$t_configs = $this->get_configs( $t_show, $t_defaults );

		# When a category is required and there is only one, select it.
		if( $t_show['category'] && $t_configs['category_required']
			&& 0 == $t_defaults['category_id'] && 1 == count( $t_configs['category'] )
		) {
			$t_defaults['category_id'] = $t_configs['category'][0]['id'];
		}

		return array(
			'project_id' => $this->project_id,
			'project_changed' => $this->project_changed,
			'show' => $t_show,
			'configs' => $t_configs,
			'defaults' => $t_defaults,
		);
	}

	/**
	 * Gets whether each field of the form is shown.
	 *
	 * @param array $p_fields The fields enabled for the report page.
	 *
	 * @return array The show flags, keyed by field.
	 */
	private function get_show( array $p_fields ): array {
		$t_show = array();

		$t_show['category'] = in_array( 'category_id', $p_fields );
		$t_show['reproducibility'] = in_array( 'reproducibility', $p_fields );
		$t_show['eta'] = in_array( 'eta', $p_fields );
		$t_show['severity'] = in_array( 'severity', $p_fields );
		$t_show['priority'] = in_array( 'priority', $p_fields );
		$t_show['steps_to_reproduce'] = in_array( 'steps_to_reproduce', $p_fields );
		$t_show['additional_info'] = in_array( 'additional_info', $p_fields );
		$t_show['status'] = in_array( 'status', $p_fields );
		$t_show['resolution'] = in_array( 'resolution', $p_fields );

		$t_show['handler'] = in_array( 'handler', $p_fields )
			&& $this->has_access( 'update_bug_assign_threshold' );

		$t_show['monitors'] = in_array( 'monitors', $p_fields )
			&& $this->has_access( 'monitor_add_others_bug_threshold' );

		$t_show['tags'] = in_array( 'tags', $p_fields )
			&& $this->has_access( 'tag_attach_threshold' );

		$t_show['view_state'] = in_array( 'view_state', $p_fields )
			&& $this->has_access( 'set_view_status_threshold' );

		$t_show['due_date'] = in_array( 'due_date', $p_fields )
			&& $this->has_access( 'due_date_update_threshold' );

		# Profiles
		$t_profiles_enabled = $this->project_config_get( 'enable_profiles' );
		$t_show['platform'] = $t_profiles_enabled && in_array( 'platform', $p_fields );
		$t_show['os'] = $t_profiles_enabled && in_array( 'os', $p_fields );
		$t_show['os_build'] = $t_profiles_enabled && in_array( 'os_build', $p_fields );
		$t_user_profiles = profile_get_all_for_user( $this->user_id );
		$t_show['profile_select'] = count( $t_user_profiles ) > 0;

		# Versions
		$t_show_versions = version_should_show_product_version( $this->project_id );
		$t_show['product_version'] = $t_show_versions && in_array( 'product_version', $p_fields );
		$t_show['product_build'] = $t_show_versions && in_array( 'product_build', $p_fields )
			&& ON == $this->project_config_get( 'enable_product_build' );
		$t_show['target_version'] = $t_show_versions && in_array( 'target_version', $p_fields )
			&& $this->has_access( 'roadmap_update_threshold' );

		# Moderation applies to the whole report, so no attachments are
		# accepted when the issue is going to be moderated.
		$t_show['attachments'] = in_array( 'attachments', $p_fields )
			&& file_allow_bug_upload( null, $this->user_id, $this->project_id )
			&& !event_signal( 'EVENT_REPORT_BUG_MODERATE_CHECK', array() );

		return $t_show;
	}

	/**
	 * Gets the settings and lists needed to render the fields.
	 *
	 * @param array $p_show     The show flags.
	 * @param array $p_defaults The default values.
	 *
	 * @return array The configs.
	 */
	private function get_configs( array $p_show, array $p_defaults ): array {
		$t_configs = array();

		$t_configs['category_required'] = OFF == $this->project_config_get( 'allow_no_category' );
		$t_configs['max_textarea_length'] = config_get_global( 'max_textarea_length' );

		if( $p_show['category'] ) {
			$t_configs['category'] = prepare_category_list(
				$p_defaults['category_id'], $this->project_id, /* enabled only */ true );
		}

		$t_enums = array( 'reproducibility', 'eta', 'severity', 'priority', 'resolution' );
		foreach( $t_enums as $t_enum ) {
			if( $p_show[$t_enum] ) {
				$t_configs[$t_enum] = prepare_enum_list( $t_enum );
			}
		}

		if( $p_show['platform'] || $p_show['os'] || $p_show['os_build'] ) {
			$t_configs['profile_freetext'] =
				OFF != $this->project_config_get( 'allow_freetext_in_profile_fields' );

			if( $p_show['profile_select'] ) {
				$t_configs['profiles'] = $this->get_profiles();
			}

			# The page shows the three fields if any of them is enabled.
			if( !$t_configs['profile_freetext'] ) {
				foreach( array( 'platform', 'os', 'os_build' ) as $t_field ) {
					$t_configs[$t_field] = prepare_profile_field_list( $t_field, $this->user_id );
				}
			}
		}

		if( $p_show['product_version'] ) {
			$t_unreleased_threshold = $this->project_config_get( 'report_issues_for_unreleased_versions_threshold' );
			if( access_has_project_level( $t_unreleased_threshold, $this->project_id, $this->user_id ) ) {
				$t_released_mask = VERSION_ALL;
			} else {
				$t_released_mask = VERSION_RELEASED;
			}
			$t_configs['product_version'] = prepare_version_list(
				$p_defaults['product_version'], $this->project_id, $t_released_mask );
		}

		if( $p_show['target_version'] ) {
			$t_configs['target_version'] = prepare_version_list(
				$p_defaults['target_version'], $this->project_id, VERSION_FUTURE );
		}

		if( $p_show['handler'] ) {
			$t_threshold = $this->project_config_get( 'handle_bug_threshold' );
			$t_configs['handler'] = prepare_user_list(
				$p_defaults['handler_id'], $this->project_id, $t_threshold );
		}

		if( $p_show['monitors'] ) {
			$t_threshold = $this->project_config_get( 'monitor_bug_threshold' );
			$t_configs['monitors'] = prepare_user_list( NO_USER, $this->project_id, $t_threshold );
		}

		if( $p_show['status'] ) {
			$t_configs['status'] = $this->get_status_list();
		}

		if( $p_show['attachments'] ) {
			$t_configs['attach_max_file_count'] = max( 1, $this->project_config_get( 'file_upload_max_num' ) );
			$t_configs['attach_max_file_size'] = file_get_max_file_size();
		}

		if( $this->clone_issue_id ) {
			$t_configs['relationship_types'] = prepare_relationship_type_list(
				/* any */ false, /* none */ true );
		}

		$t_configs['custom_fields'] = $this->get_custom_fields();

		return $t_configs;
	}

	/**
	 * Gets the profiles of the user.
	 *
	 * @return array The profiles, each with id, platform, os, os_build and
	 *               the label to display.
	 */
	private function get_profiles(): array {
		$t_profiles = array();
		foreach( profile_get_all_for_user( $this->user_id ) as $t_profile ) {
			$t_profiles[] = array(
				'id' => (int)$t_profile['id'],
				'platform' => $t_profile['platform'],
				'os' => $t_profile['os'],
				'os_build' => $t_profile['os_build'],
				'label' => $t_profile['platform'] . ' ' . $t_profile['os'] . ' ' . $t_profile['os_build'],
			);
		}

		return $t_profiles;
	}

	/**
	 * Gets the statuses that the user can report the issue with.
	 *
	 * @return array The statuses, each with id, name and label.
	 */
	private function get_status_list(): array {
		$t_status_string = $this->project_config_get( 'status_enum_string' );
		$t_labels = get_status_option_list(
			access_get_project_level( $this->project_id, $this->user_id ),
			$this->project_config_get( 'bug_submit_status' ),
			true,
			ON == $this->project_config_get( 'allow_reporter_close' ),
			$this->project_id );

		$t_statuses = array();
		foreach( $t_labels as $t_id => $t_label ) {
			$t_statuses[] = array(
				'id' => (int)$t_id,
				'name' => MantisEnum::getLabel( $t_status_string, $t_id ),
				'label' => $t_label,
			);
		}

		return $t_statuses;
	}

	/**
	 * Gets the definitions of the custom fields to show on the form.
	 *
	 * @return array The custom field definitions.
	 */
	private function get_custom_fields(): array {
		$t_custom_fields = array();

		$t_field_ids = custom_field_get_linked_ids( $this->project_id );
		foreach( $t_field_ids as $t_field_id ) {
			$t_def = custom_field_get_definition( $t_field_id );
			$t_shown = $t_def['display_report'] || $t_def['require_report'];
			if( $t_shown && custom_field_has_write_access_to_project( $t_field_id, $this->project_id, $this->user_id ) ) {
				$t_custom_fields[] = $t_def;
			}
		}

		return $t_custom_fields;
	}

	/**
	 * Gets the initial value of each field.
	 *
	 * When cloning, they are the values of the cloned issue. Otherwise, they
	 * are the values in the query, or the configured defaults for those not
	 * specified.
	 *
	 * @param array $p_show The show flags.
	 *
	 * @return array The default values, keyed by field.
	 */
	private function get_defaults( array $p_show ): array {
		if( $this->clone_issue_id ) {
			$t_defaults = $this->get_clone_defaults();
		} else {
			$t_defaults = $this->get_query_defaults();
		}

		# The user's default profile is selected when no profile is specified.
		if( 0 == $t_defaults['profile_id'] ) {
			$t_defaults['profile_id'] = profile_get_default( $this->user_id );
		}

		$t_defaults['status'] = (int)$this->project_config_get( 'bug_submit_status' );
		$t_defaults['resolution'] = (int)$this->project_config_get( 'default_bug_resolution' );

		$t_defaults['tag_string'] = '';
		if( $this->clone_issue_id && $p_show['tags'] ) {
			$t_tag_names = array();
			foreach( tag_bug_get_attached( $this->clone_issue_id ) as $t_tag ) {
				$t_tag_names[] = $t_tag['name'];
			}

			$t_tag_separator = $this->project_config_get( 'tag_separator' );
			$t_defaults['tag_string'] = implode( $t_tag_separator, $t_tag_names );
		}

		if( $this->clone_issue_id ) {
			$t_defaults['relationship_type'] =
				(int)$this->project_config_get( 'default_bug_relationship_clone' );
		}

		return $t_defaults;
	}

	/**
	 * Gets the initial values of the fields from the issue being cloned.
	 *
	 * @return array The default values, keyed by field.
	 */
	private function get_clone_defaults(): array {
		$t_issue = bug_get( $this->clone_issue_id, true );

		return array(
			'build' => $t_issue->build,
			'platform' => $t_issue->platform,
			'os' => $t_issue->os,
			'os_build' => $t_issue->os_build,
			'product_version' => $t_issue->version,
			'target_version' => $t_issue->target_version,
			'profile_id' => 0,
			'handler_id' => (int)$t_issue->handler_id,
			'category_id' => (int)$t_issue->category_id,
			'reproducibility' => (int)$t_issue->reproducibility,
			'eta' => (int)$t_issue->eta,
			'severity' => (int)$t_issue->severity,
			'priority' => (int)$t_issue->priority,
			'summary' => $t_issue->summary,
			'description' => $t_issue->description,
			'steps_to_reproduce' => $t_issue->steps_to_reproduce,
			'additional_info' => $t_issue->additional_information,
			'view_state' => (int)$t_issue->view_state,
			'due_date' => $this->format_due_date( $t_issue->due_date ),
		);
	}

	/**
	 * Gets the initial values of the fields from the query, using the
	 * configured defaults for the fields not specified.
	 *
	 * @return array The default values, keyed by field.
	 * @throws ClientException
	 */
	private function get_query_defaults(): array {
		$t_defaults = array();

		$t_string_fields = array(
			'build', 'platform', 'os', 'os_build', 'product_version',
			'target_version', 'summary' );
		foreach( $t_string_fields as $t_field ) {
			$t_defaults[$t_field] = (string)$this->query( $t_field, '' );
		}

		$t_int_fields = array( 'profile_id', 'handler_id', 'category_id' );
		foreach( $t_int_fields as $t_field ) {
			$t_defaults[$t_field] = (int)$this->query( $t_field, 0 );
		}

		$t_string_configs = array(
			'description' => 'default_bug_description',
			'steps_to_reproduce' => 'default_bug_steps_to_reproduce',
			'additional_info' => 'default_bug_additional_info',
		);
		foreach( $t_string_configs as $t_field => $t_config ) {
			$t_default = $this->project_config_get( $t_config );
			$t_defaults[$t_field] = (string)$this->query( $t_field, $t_default );
		}

		$t_int_configs = array(
			'reproducibility' => 'default_bug_reproducibility',
			'eta' => 'default_bug_eta',
			'severity' => 'default_bug_severity',
			'priority' => 'default_bug_priority',
			'view_state' => 'default_bug_view_status',
		);
		foreach( $t_int_configs as $t_field => $t_config ) {
			$t_default = $this->project_config_get( $t_config );
			$t_defaults[$t_field] = (int)$this->query( $t_field, $t_default );
		}

		# An empty due date means no due date, rather than the default one.
		$t_due_date = $this->query( 'due_date' );
		if( $t_due_date === null ) {
			$t_due_date = date_strtotime( $this->project_config_get( 'due_date_default' ) );
		} else if( $t_due_date === '' ) {
			$t_due_date = date_get_null();
		} else if( !is_numeric( $t_due_date ) ) {
			throw new ClientException(
				"'due_date' must be a timestamp",
				ERROR_INVALID_FIELD_VALUE,
				array( 'due_date' ) );
		}
		$t_defaults['due_date'] = $this->format_due_date( (int)$t_due_date );

		return $t_defaults;
	}

	/**
	 * Formats a due date for display.
	 *
	 * @param int $p_due_date The due date timestamp, or the null date.
	 *
	 * @return string The formatted due date, or an empty string for no due date.
	 */
	private function format_due_date( $p_due_date ): string {
		if( date_is_null( $p_due_date ) ) {
			return '';
		}

		# The date format is a user preference.
		return date( config_get( 'normal_date_format' ), $p_due_date );
	}

	/**
	 * Checks whether the user has the access level of a threshold setting in
	 * the project the issue is reported to.
	 *
	 * @param string $p_threshold_config The threshold configuration option name.
	 *
	 * @return bool true if the user has access, false otherwise.
	 */
	private function has_access( string $p_threshold_config ): bool {
		$t_threshold = $this->project_config_get( $p_threshold_config );

		return access_has_project_level( $t_threshold, $this->project_id, $this->user_id );
	}
}
