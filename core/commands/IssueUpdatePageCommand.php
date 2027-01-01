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
require_api( 'file_api.php' );
require_api( 'helper_api.php' );
require_api( 'last_visited_api.php' );
require_api( 'prepare_api.php' );
require_api( 'tag_api.php' );
require_api( 'utility_api.php' );
require_api( 'version_api.php' );

global $g_absolute_path;
$t_soap_dir = $g_absolute_path . 'api/soap/';
require_once( $t_soap_dir . 'mc_api.php' );
require_once( $t_soap_dir . 'mc_issue_api.php' );

use Mantis\Exceptions\ClientException;

/**
 * A command that returns the information needed to render the page for
 * updating an issue.
 *
 * It does not update the issue.
 *
 * Sample:
 * {
 *   "query": {
 *     "issue_id": 1234,
 *     "reporter_edit": false
 *   }
 * }
 *
 * Query:
 * - issue_id: The issue to update.
 * - reporter_edit: Optional, default false. Whether to return the list of
 *   users the reporter can be changed to, which can be long.
 *
 * Result:
 * - issue: The issue, as in the REST API, with the fields that the page can
 *   show. It also has overdue, the warning level of the due date, if there
 *   is one, and each tag has user_id, the user who attached it. The
 *   attachments are those of the issue, without the ones of its notes. As in
 *   the REST API, what the user cannot view and empty values are left out.
 * - show: Whether each field of the page is shown (bool).
 * - permissions: What the user can do (bool). A field may be shown without
 *   being editable, for which there are view_state_update, reporter_update,
 *   handler_update and due_date_update. The others are note_add,
 *   note_set_view_state, time_tracking_edit, attachment_add, tag_attach,
 *   tag_create, tag_detach:* for any tag, and tag_detach:own for the tags
 *   that the user attached or created.
 * - configs: Settings and lists needed to render the fields. The lists have
 *   the id and name of each entry, as in other APIs, and the label to
 *   display. They are category, view_state, reporters, handlers, priority,
 *   severity, reproducibility, status, resolution, projection, eta, platform,
 *   os, os_build, version, target_version and fixed_in_version. A list is
 *   present only if its field is shown and can be updated. The platform, os
 *   and os_build lists are present only if free text is not allowed, and the
 *   reporters only if requested. The note_private setting is whether notes
 *   are private by default, and is present only if a note can be added. The
 *   tags, with a description instead of a label, are present only if shown
 *   and the user can attach tags. The attach_max_file_count and
 *   attach_max_file_size (in bytes) are present only if attachments are shown
 *   and can be added.
 * - defaults: The values to select instead of the ones of the issue. It has
 *   the category id, only if the issue has no category, one is required and
 *   there is only one.
 */
class IssueUpdatePageCommand extends Command {
	/**
	 * The fields of the issue to return.
	 */
	private const ISSUE_FIELDS = array(
		'id', 'summary', 'description', 'steps_to_reproduce',
		'additional_information', 'project', 'category', 'version',
		'fixed_in_version', 'target_version', 'reporter', 'handler', 'status',
		'resolution', 'view_state', 'priority', 'severity', 'reproducibility',
		'projection', 'eta', 'build', 'platform', 'os', 'os_build', 'due_date',
		'created_at', 'updated_at', 'custom_fields', 'tags', 'attachments',
	);

	/**
	 * The id of the issue to update.
	 *
	 * @var int
	 */
	private $issue_id;

	/**
	 * The issue to update.
	 *
	 * @var BugData
	 */
	private $issue_data;

	/**
	 * The project of the issue.
	 *
	 * @var int
	 */
	private $project_id;

	/**
	 * The id of the user updating the issue.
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

		$this->issue_id = helper_parse_issue_id( $this->query( 'issue_id' ) );
		bug_ensure_exists( $this->issue_id );

		$this->issue_data = bug_get( $this->issue_id, true );
		$this->project_id = (int)$this->issue_data->project_id;
		$this->project_push_current( $this->project_id );

		if( !$this->has_access( 'view_bug_threshold' ) || !$this->has_access( 'update_bug_threshold' ) ) {
			throw new ClientException(
				sprintf( "Access denied to update issue '%d'", $this->issue_id ),
				ERROR_ACCESS_DENIED );
		}

		if( bug_is_readonly( $this->issue_id ) ) {
			throw new ClientException(
				sprintf( "Issue '%d' is read-only", $this->issue_id ),
				ERROR_BUG_READ_ONLY_ACTION_DENIED,
				array( $this->issue_id ) );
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
		$t_permissions = $this->get_permissions();

		$t_fields = $this->project_config_get( 'bug_update_page_fields' );
		$t_fields = columns_filter_disabled( $t_fields );
		$t_show = $this->get_show( $t_fields, $t_permissions );

		$t_configs = $this->get_configs( $t_show, $t_permissions );

		# When a category is required and there is only one, select it.
		$t_defaults = array();
		if( $t_show['category'] && $t_configs['category_required']
			&& 0 == $this->issue_data->category_id && 1 == count( $t_configs['category'] )
		) {
			$t_defaults['category'] = $t_configs['category'][0]['id'];
		}

		$t_issue = $this->get_issue( $t_show );

		# Mark the issue as visited so that it appears on the last visited list.
		last_visited_issue( $this->issue_id );

		return array(
			'issue' => $t_issue,
			'show' => $t_show,
			'permissions' => $t_permissions,
			'configs' => $t_configs,
			'defaults' => $t_defaults,
		);
	}

	/**
	 * Gets the issue, as in the REST API.
	 *
	 * @param array $p_show The show flags.
	 *
	 * @return array The issue.
	 */
	private function get_issue( array $p_show ): array {
		ApiObjectFactory::$soap = false;

		$t_lang = mci_get_user_lang( $this->user_id );
		$t_issue = mci_issue_data_as_array( $this->issue_data, $this->user_id, $t_lang, self::ISSUE_FIELDS );

		# The REST API leaves these out if they cannot be free text, or if the
		# user cannot view the roadmap. A form without the current value would
		# clear it when submitted.
		foreach( array( 'platform', 'os', 'os_build' ) as $t_field ) {
			if( $p_show[$t_field] && !is_blank( $this->issue_data->$t_field ) ) {
				$t_issue[$t_field] = $this->issue_data->$t_field;
			}
		}
		if( $p_show['target_version'] && !isset( $t_issue['target_version'] ) ) {
			$t_version = mci_get_version( $this->issue_data->target_version, $this->project_id );
			if( $t_version !== null ) {
				$t_issue['target_version'] = $t_version;
			}
		}

		# Whether a tag can be detached depends on who attached it.
		if( isset( $t_issue['tags'] ) ) {
			$t_issue['tags'] = array();
			foreach( tag_bug_get_attached( $this->issue_id ) as $t_tag ) {
				$t_issue['tags'][] = array(
					'id' => (int)$t_tag['id'],
					'name' => $t_tag['name'],
					'user_id' => (int)$t_tag['user_attached'],
				);
			}
		}

		if( isset( $t_issue['due_date'] ) ) {
			$t_overdue_level = bug_overdue_level( $this->issue_id );
			if( $t_overdue_level !== false ) {
				$t_issue['overdue'] = $t_overdue_level;
			}
		}

		return $t_issue;
	}

	/**
	 * Gets whether each field of the page is shown.
	 *
	 * @param array $p_fields      The fields enabled for the update page.
	 * @param array $p_permissions The permissions of the user.
	 *
	 * @return array The show flags, keyed by field.
	 */
	private function get_show( array $p_fields, array $p_permissions ): array {
		$t_show = array();

		$t_show['id'] = in_array( 'id', $p_fields );
		$t_show['project'] = in_array( 'project', $p_fields );
		$t_show['category'] = in_array( 'category_id', $p_fields );
		$t_show['view_state'] = in_array( 'view_state', $p_fields );
		$t_show['created_at'] = in_array( 'date_submitted', $p_fields );
		$t_show['updated_at'] = in_array( 'last_updated', $p_fields );
		$t_show['reporter'] = in_array( 'reporter', $p_fields );
		$t_show['priority'] = in_array( 'priority', $p_fields );
		$t_show['severity'] = in_array( 'severity', $p_fields );
		$t_show['reproducibility'] = in_array( 'reproducibility', $p_fields );
		$t_show['status'] = in_array( 'status', $p_fields );
		$t_show['resolution'] = in_array( 'resolution', $p_fields );
		$t_show['projection'] = in_array( 'projection', $p_fields );
		$t_show['eta'] = in_array( 'eta', $p_fields );
		$t_show['summary'] = in_array( 'summary', $p_fields );
		$t_show['description'] = in_array( 'description', $p_fields );
		$t_show['steps_to_reproduce'] = in_array( 'steps_to_reproduce', $p_fields );
		$t_show['additional_information'] = in_array( 'additional_info', $p_fields );

		$t_show['attachments'] = in_array( 'attachments', $p_fields );

		$t_show['tags'] = in_array( 'tags', $p_fields )
			&& $this->has_access( 'tag_view_threshold' );

		$t_show['handler'] = in_array( 'handler', $p_fields )
			&& $this->has_access( 'view_handler_threshold' );

		$t_show['due_date'] = in_array( 'due_date', $p_fields )
			&& $this->has_access( 'due_date_view_threshold' );

		# Profiles
		$t_profiles_enabled = ON == $this->project_config_get( 'enable_profiles' );
		$t_show['platform'] = $t_profiles_enabled && in_array( 'platform', $p_fields );
		$t_show['os'] = $t_profiles_enabled && in_array( 'os', $p_fields );
		$t_show['os_build'] = $t_profiles_enabled && in_array( 'os_build', $p_fields );

		# Versions
		$t_show_versions = version_should_show_product_version( $this->project_id );
		$t_show['version'] = $t_show_versions && in_array( 'product_version', $p_fields );
		$t_show['product_build'] = $t_show_versions && in_array( 'product_build', $p_fields )
			&& ON == $this->project_config_get( 'enable_product_build' );
		$t_show['target_version'] = $t_show_versions && in_array( 'target_version', $p_fields )
			&& $this->has_access( 'roadmap_update_threshold' );
		$t_show['fixed_in_version'] = $t_show_versions && in_array( 'fixed_in_version', $p_fields );

		# Whether the note is private, which only matters to users who can
		# view private notes.
		$t_show['note_private'] = $p_permissions['note_add']
			&& $this->has_access( 'private_bugnote_threshold' );

		return $t_show;
	}

	/**
	 * Gets the permissions that impact the page.
	 *
	 * @return array The permissions (key is permission, value is bool).
	 */
	private function get_permissions(): array {
		$t_permissions = array();

		$t_permissions['view_state_update'] = $this->has_access( 'change_view_status_threshold' );
		$t_permissions['handler_update'] = $this->has_access( 'update_bug_assign_threshold' );
		$t_permissions['due_date_update'] = $this->has_access( 'due_date_update_threshold' );

		# Users who can only view their own issues cannot change the reporter.
		$t_permissions['reporter_update'] = !access_has_limited_view( $this->project_id, $this->user_id );

		# Notes
		$t_permissions['note_add'] = $this->has_access( 'add_bugnote_threshold' );
		$t_permissions['note_set_view_state'] = $t_permissions['note_add']
			&& $this->has_access( 'set_view_status_threshold' );

		# Time is tracked by adding a note
		$t_permissions['time_tracking_edit'] = $t_permissions['note_add']
			&& $this->project_config_get( 'time_tracking_enabled' )
			&& $this->has_access( 'time_tracking_edit_threshold' );

		$t_permissions['attachment_add'] = file_allow_bug_upload( $this->issue_id, $this->user_id );

		# Tags
		$t_permissions['tag_attach'] = $this->has_access( 'tag_attach_threshold' );
		$t_permissions['tag_create'] = tag_can_create( $this->user_id );
		$t_permissions['tag_detach:*'] = $this->has_access( 'tag_detach_threshold' );
		$t_permissions['tag_detach:own'] = $this->has_access( 'tag_detach_own_threshold' );

		return $t_permissions;
	}

	/**
	 * Gets the settings and lists needed to render the fields.
	 *
	 * @param array $p_show        The show flags.
	 * @param array $p_permissions The permissions of the user.
	 *
	 * @return array The configs.
	 */
	private function get_configs( array $p_show, array $p_permissions ): array {
		$t_issue = $this->issue_data;
		$t_configs = array();

		$t_configs['category_required'] = OFF == $this->project_config_get( 'allow_no_category' );
		$t_configs['max_textarea_length'] = config_get_global( 'max_textarea_length' );

		if( $p_show['category'] ) {
			$t_configs['category'] = prepare_category_list(
				$t_issue->category_id, $this->project_id, /* enabled only */ true );
		}

		if( $p_show['view_state'] && $p_permissions['view_state_update'] ) {
			$t_configs['view_state'] = prepare_enum_list( 'view_state' );
		}

		$t_enums = array( 'priority', 'severity', 'reproducibility', 'resolution', 'projection', 'eta' );
		foreach( $t_enums as $t_enum ) {
			if( $p_show[$t_enum] ) {
				$t_configs[$t_enum] = prepare_enum_list( $t_enum );
			}
		}

		if( $p_show['status'] ) {
			$t_statuses = prepare_status_list(
				$t_issue->status,
				access_can_close_bug( $t_issue, $this->user_id ),
				$this->project_id );
			array_multisort( array_column( $t_statuses, 'id' ), $t_statuses );
			$t_configs['status'] = $t_statuses;
		}

		if( $p_show['reporter'] && $p_permissions['reporter_update'] && $this->query( 'reporter_edit' ) ) {
			$t_threshold = $this->project_config_get( 'report_bug_threshold' );
			$t_configs['reporters'] = prepare_user_list(
				$t_issue->reporter_id, $this->project_id, $t_threshold );
		}

		if( $p_show['handler'] && $p_permissions['handler_update'] ) {
			$t_threshold = $this->project_config_get( 'handle_bug_threshold' );
			$t_configs['handlers'] = prepare_user_list(
				$t_issue->handler_id, $this->project_id, $t_threshold );
		}

		if( $p_show['platform'] || $p_show['os'] || $p_show['os_build'] ) {
			$t_configs['profile_freetext'] =
				OFF != $this->project_config_get( 'allow_freetext_in_profile_fields' );

			foreach( array( 'platform', 'os', 'os_build' ) as $t_field ) {
				if( $p_show[$t_field] && !$t_configs['profile_freetext'] ) {
					$t_configs[$t_field] = prepare_profile_field_list( $t_field, $this->user_id );
				}
			}
		}

		if( $p_show['version'] ) {
			if( $this->has_access( 'report_issues_for_unreleased_versions_threshold' ) ) {
				$t_released_mask = VERSION_ALL;
			} else {
				$t_released_mask = VERSION_RELEASED;
			}
			$t_configs['version'] = prepare_version_list(
				$t_issue->version, $this->project_id, $t_released_mask );
		}

		if( $p_show['target_version'] ) {
			$t_configs['target_version'] = prepare_version_list(
				$t_issue->target_version, $this->project_id, VERSION_FUTURE );
		}

		if( $p_show['fixed_in_version'] ) {
			$t_configs['fixed_in_version'] = prepare_version_list(
				$t_issue->fixed_in_version, $this->project_id, VERSION_ALL );
		}

		if( $p_permissions['note_add'] ) {
			$t_configs['note_private'] = VS_PRIVATE == $this->project_config_get( 'default_bugnote_view_status' );
		}

		if( $p_show['tags'] && $p_permissions['tag_attach'] ) {
			$t_configs['tags'] = prepare_tag_list();
		}

		if( $p_show['attachments'] && $p_permissions['attachment_add'] ) {
			$t_configs['attach_max_file_count'] = max( 1, $this->project_config_get( 'file_upload_max_num' ) );
			$t_configs['attach_max_file_size'] = file_get_max_file_size();
		}

		$t_configs['custom_fields'] = $this->get_custom_fields();

		return $t_configs;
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
			$t_shown = $t_def['display_update'] || $t_def['require_update'];
			if( $t_shown && custom_field_has_write_access( $t_field_id, $this->issue_id, $this->user_id ) ) {
				$t_custom_fields[] = $t_def;
			}
		}

		return $t_custom_fields;
	}

	/**
	 * Checks whether the user has the access level of a threshold setting for
	 * the issue.
	 *
	 * @param string $p_threshold_config The threshold configuration option name.
	 *
	 * @return bool true if the user has access, false otherwise.
	 */
	private function has_access( string $p_threshold_config ): bool {
		$t_threshold = $this->project_config_get( $p_threshold_config );

		return access_has_bug_level( $t_threshold, $this->issue_id, $this->user_id );
	}
}
