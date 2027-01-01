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

/**
 * Prepare API
 *
 * Handles preparation of strings prior to be printed or stored.
 *
 * @package CoreAPI
 * @subpackage PrepareAPI
 * @copyright Copyright 2000 - 2002  Kenzaburo Ito - kenito@300baud.org
 * @copyright Copyright 2002  MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 *
 * @uses access_api.php
 * @uses category_api.php
 * @uses config_api.php
 * @uses constant_inc.php
 * @uses helper_api.php
 * @uses lang_api.php
 * @uses print_api.php
 * @uses profile_api.php
 * @uses project_api.php
 * @uses relationship_api.php
 * @uses string_api.php
 * @uses user_api.php
 * @uses version_api.php
 */

use Mantis\Exceptions\ClientException;

require_api( 'access_api.php' );
require_api( 'category_api.php' );
require_api( 'config_api.php' );
require_api( 'constant_inc.php' );
require_api( 'helper_api.php' );
require_api( 'lang_api.php' );
require_api( 'print_api.php' );
require_api( 'profile_api.php' );
require_api( 'project_api.php' );
require_api( 'relationship_api.php' );
require_api( 'string_api.php' );
require_api( 'tag_api.php' );
require_api( 'user_api.php' );
require_api( 'version_api.php' );

/**
 * Return a ready-to-use mailto: URL.
 *
 * No validation is performed on the e-mail address, it is the caller's
 * responsibility to ensure it is valid and not empty.
 *
 * @param string $p_email   Target e-mail address
 * @param string $p_subject Optional e-mail subject
 *
 * @return string
 */
function prepare_mailto_url ( $p_email, $p_subject = '' ) {
	# If we apply string_url() to the whole mailto: link then the @ gets
	# turned into a %40 and you can't right click in browsers to use the
	# Copy Email Address functionality.
	if( $p_subject ) {
		# URL-encoding the subject is required otherwise special characters
		# (ampersand for example) will truncate the text
		$p_subject = '?subject=' . string_url( $p_subject );
	}
	$t_mailto = 'mailto:' . $p_email . $p_subject;

	return string_attribute( $t_mailto );
}

/**
 * return an HTML link with mailto: href.
 *
 * If user does not have access level required to see email addresses, the
 * function will only return the display text (with tooltip if provided).
 *
 * @param string $p_email           Email address to prepare.
 * @param string $p_text            Display text for the hyperlink.
 * @param string $p_subject         Optional e-mail subject
 * @param string  $p_tooltip        Optional tooltip to show.
 * @param boolean $p_show_as_button If true, show link as button with envelope
 *                                  icon, otherwise display a plain-text link.
 *
 * @return string
 */
function prepare_email_link( $p_email, $p_text, $p_subject = '', $p_tooltip ='', $p_show_as_button = false ) {
	$t_text = string_attribute( $p_text );
	if( !is_blank( $p_tooltip ) && $p_tooltip != $p_text ) {
		$t_tooltip = ' title="' . string_attribute( $p_tooltip ) . '"';
	} else {
		$t_tooltip = '';
	}

	if( !access_has_project_level( config_get( 'show_user_email_threshold' ) ) ) {
		return $t_tooltip ? '<a' . $t_tooltip . '>' . $t_text . '</a>' : $t_text;
	}

	$t_mailto = prepare_mailto_url( $p_email, $p_subject );

	if( $p_show_as_button ) {
		$t_class = ' class="noprint blue zoom-130"';
		$t_text = icon_get( 'fa-envelope-o', 'bigger-115' )
			. ( $t_text ? "&nbsp;$t_text" : '' );
	} else {
		$t_class = '';
	}

	return sprintf( '<a href="%s"%s%s>%s</a>',
		$t_mailto,
		$t_tooltip,
		$t_class,
		$t_text
	);
}

/**
 * Prepares the name of the user given the id.
 * Also can make it a link to user info page.
 * @param integer $p_user_id  A valid user identifier.
 * @param boolean $p_link     Whether to include an html link
 * @return string
 */
function prepare_user_name( $p_user_id, $p_link = true ) {
	# Catch a user_id of NO_USER (like when a handler hasn't been assigned)
	if( NO_USER == $p_user_id ) {
		return '';
	}

	$t_username = user_get_username( $p_user_id );
	$t_name = user_get_name( $p_user_id );
	if( $t_username != $t_name ) {
		$t_tooltip = ' title="' . string_attribute( $t_username ) . '"';
	} else {
		$t_tooltip = '';
	}

	$t_name = string_attribute( $t_name );

	if( user_exists( $p_user_id ) && user_get_field( $p_user_id, 'enabled' ) ) {
		if( $p_link ) {
			return '<a' . $t_tooltip . ' href="' . string_sanitize_url( 'view_user_page.php?id=' . $p_user_id, true ) . '">' . $t_name . '</a>';
		} else {
			return '<span ' . $t_tooltip . '>' . $t_name . '</span>';
		}
	}

	return '<del ' . $t_tooltip . '>' . $t_name . '</del>';
}

/**
 * Prepares Version string for output.
 *
 * A function that prepares the version string for outputting to the user on
 * view / print issue pages. This function will add the version date, if
 * appropriate {@see $g_show_version_dates_threshold}.
 *
 * @param integer      $p_project_id    The project id to use as context.
 * @param integer      $p_version_id    The version id. If false then this
 *                                      method will return an empty string.
 * @param boolean|null $p_show_project  Whether to include the project name or
 *                                      not, null means include the project if
 *                                      different from current context.
 *
 * @return string The formatted version string.
 * @throws ClientException if the version id does not exist.
 */
function prepare_version_string( $p_project_id, $p_version_id, $p_show_project = null ) {
	$t_version_text = version_full_name( $p_version_id, $p_show_project, $p_project_id );

    $t_show_version_dates = config_get('show_version_dates_threshold', null, null, $p_project_id);
    if( access_has_project_level( $t_show_version_dates, $p_project_id ) ) {
		$t_date_order = version_get_field( $p_version_id, 'date_order' );
		if( $t_date_order != date_get_null() ) {
			$t_short_date_format = config_get( 'short_date_format', null, null, $p_project_id );
			$t_version_text .= ' (' . date( $t_short_date_format, $t_date_order ) . ')';
		}
	}

	return $t_version_text;
}

/**
 * Prepares avatar for raw outputting (only avatar image).
 *
 * @param Avatar $p_avatar          An instance of class Avatar.
 * @param string $p_class_prefix    CSS class prefix to add to the avatar's surrounding div and to the img.
 *   The CSS classes to implement will be named [$p_class_prefix]-avatar_container-[$p_size] and 
 *   [$p_class_prefix]-avatar-[$p_size].
 * @param integer $p_size           Image maximum size.
 * @return string the HTML string of the avatar.
 */
function prepare_raw_avatar( $p_avatar, $p_class_prefix, $p_size) {
	if( $p_avatar === null ) {
		return '';
	}

	$t_image = htmlspecialchars( $p_avatar->image );
	$t_text = htmlspecialchars( $p_avatar->text );

	$t_avatar_class = $p_class_prefix . '-avatar' . '-' . $p_size;
	return '<img class="' . $t_avatar_class . '" src="' . $t_image . '" alt="' .
			$t_text . '" />';
}

/**
 * Prepares avatar for outputting.
 *
 * @param Avatar $p_avatar          An instance of class Avatar.
 * @param string $p_class_prefix    CSS class prefix to add to the avatar's surrounding div and to the img.
 *   The CSS classes to implement will be named [$p_class_prefix]-avatar-container-[$p_size] and
 *   [$p_class_prefix]-avatar-[$p_size].
 * @param integer $p_size           Image maximum size.
 * @return string the HTML string of the avatar.
 */
function prepare_avatar( $p_avatar, $p_class_prefix, $p_size ) {
	if( $p_avatar === null ) {
		return '';
	}

	$t_link = htmlspecialchars( $p_avatar->link );

	$t_container_class = $p_class_prefix . '-avatar-container' . '-' . $p_size;
	return '<div class="' . $t_container_class . '">' . 
			'<a rel="nofollow" href="' . $t_link . '">' .
			prepare_raw_avatar( $p_avatar, $p_class_prefix, $p_size ) . 
			'</a></div>';
}

/**
 * Prepares the list of categories that can be selected for an issue.
 *
 * Each entry has the id and name of the category, as in other APIs, the
 * label to display, which includes the project name for the categories that
 * are not of the project, and whether the category is enabled.
 *
 * Since categories can be orphaned, the category specified is added to the
 * list if it is not already in it.
 *
 * @param int      $p_category_id  The selected category id, or 0 for none.
 * @param int|null $p_project_id   The project id, or null for the current project.
 * @param bool      $p_enabled_only True to exclude disabled categories.
 *
 * @return array The categories, each with id, name, label and enabled.
 */
function prepare_category_list( $p_category_id = 0, $p_project_id = null, $p_enabled_only = false ): array {
	if( null === $p_project_id ) {
		$t_project_id = helper_get_current_project();
	} else {
		$t_project_id = $p_project_id;
	}

	$t_rows = category_get_all_rows( $t_project_id, null, true, $p_enabled_only );

	# Add the selected category if it is not in the list
	if( $p_category_id != 0
		&& !in_array( $p_category_id, array_column( $t_rows, 'id' ) )
	) {
		$t_rows[] = category_get_row( $p_category_id );
	}

	$t_categories = array();
	foreach( $t_rows as $t_row ) {
		$t_category_id = (int)$t_row['id'];
		$t_categories[] = array(
			'id' => $t_category_id,
			'name' => $t_row['name'],
			'label' => category_full_name( $t_category_id, $t_row['project_id'] != $t_project_id ),
			'enabled' => category_is_enabled( $t_category_id ),
		);
	}

	return $t_categories;
}

/**
 * Prepares the list of values of an enumeration.
 *
 * Each entry has the id and name of the value, as in other APIs, and the
 * localized label to display.
 *
 * @param string $p_enum_name Name of the enumeration (e.g. 'severity').
 *
 * @return array The values, each with id, name and label.
 */
function prepare_enum_list( $p_enum_name ): array {
	$t_enum_string = config_get( $p_enum_name . '_enum_string' );
	$t_localized_string = lang_get( $p_enum_name . '_enum_string' );

	$t_values = array();
	foreach( MantisEnum::getValues( $t_enum_string ) as $t_id ) {
		$t_values[] = array(
			'id' => $t_id,
			'name' => MantisEnum::getLabel( $t_enum_string, $t_id ),
			'label' => MantisEnum::getLocalizedLabel( $t_enum_string, $t_localized_string, $t_id ),
		);
	}

	return $t_values;
}

/**
 * Prepares the list of statuses that the current user can set an issue to.
 *
 * Each entry has the id and name of the status, as in other APIs, and the
 * localized label to display. The current status is always included. The
 * statuses are in the order of the workflow, if one is defined.
 *
 * @param int      $p_status      The current status of the issue.
 * @param bool     $p_allow_close True to include the closed status if the
 *                                issue is resolved, even if the user does not
 *                                have the access level to set it.
 * @param int|null $p_project_id  The project id, or null for the current project.
 *
 * @return array The statuses, each with id, name and label.
 */
function prepare_status_list( $p_status, $p_allow_close = false, $p_project_id = null ): array {
	$t_project_id = $p_project_id ?? helper_get_current_project();

	$t_enum_string = config_get( 'status_enum_string', null, null, $t_project_id );
	$t_labels = get_status_option_list(
		access_get_project_level( $t_project_id ),
		$p_status,
		/* show current */ true,
		$p_allow_close,
		$t_project_id );

	$t_statuses = array();
	foreach( $t_labels as $t_id => $t_label ) {
		$t_statuses[] = array(
			'id' => (int)$t_id,
			'name' => MantisEnum::getLabel( $t_enum_string, $t_id ),
			'label' => $t_label,
		);
	}

	return $t_statuses;
}

/**
 * Prepares the list of versions that can be selected.
 *
 * It includes, for each project, the directly linked versions and the
 * inherited versions if applicable. Obsolete versions are included only if
 * selected. Each entry has the id and name of the version, as in other APIs,
 * and the label to display, which is shortened to the maximum length of
 * dropdowns.
 *
 * @param string|array       $p_version     The selected version, or an array of them.
 * @param int|array|null $p_project_ids A project id, an array of ids, or null for the current project.
 * @param int|null       $p_released    One of VERSION_ALL, VERSION_FUTURE or VERSION_RELEASED
 *                                          to define which versions to include.
 *
 * @return array The versions, each with id, name and label.
 */
function prepare_version_list( $p_version = '', $p_project_ids = null, $p_released = VERSION_ALL ): array {
	if( null === $p_project_ids ) {
		$p_project_ids = helper_get_current_project();
	}
	$t_project_ids = is_array( $p_project_ids ) ? $p_project_ids : array( $p_project_ids );

	$t_rows = version_get_all_rows( $t_project_ids, $p_released, true );

	# Ensure the selected version (if specified) is included in the list
	# Note: Filter API specifies selected versions as an array
	if( !is_array( $p_version ) && !empty( $p_version ) ) {
		foreach( $t_project_ids as $t_project_id ) {
			$t_version_id = version_get_id( $p_version, $t_project_id );
			if( $t_version_id !== false ) {
				$t_rows[] = version_cache_row( $t_version_id );
				break;
			}
		}
	}

	$t_max_length = config_get( 'max_dropdown_length' );
	$t_show_project_name = count( $t_project_ids ) > 1;

	$t_listed = array();
	$t_versions = array();
	foreach( $t_rows as $t_row ) {
		# Skip an obsolete version, unless it is the selected one
		if( ( (int)$t_row['obsolete'] ) == 1 && $t_row['version'] != $p_version ) {
			continue;
		}

		if( in_array( $t_row['version'], $t_listed, true ) ) {
			continue;
		}
		$t_listed[] = $t_row['version'];

		$t_label = prepare_version_string( $t_row['project_id'], $t_row['id'], $t_show_project_name );
		$t_versions[] = array(
			'id' => (int)$t_row['id'],
			'name' => $t_row['version'],
			'label' => string_shorten( $t_label, $t_max_length ),
		);
	}

	return $t_versions;
}

/**
 * Prepares the list of users that have an access level in a project.
 *
 * Each entry has the id and username of the user, as in other APIs, and the
 * label to display, which is the user's expanded name. The list is sorted
 * by name.
 *
 * @param int|array $p_user_id    The selected user id, or an array of them.
 *                                    A single user that is not in the project
 *                                    is added to the list.
 * @param int|null  $p_project_id The project id, or null for the current
 *                                    project, or ALL_PROJECTS for the users of
 *                                    all the projects accessible to the user.
 * @param int       $p_access     The minimum access level.
 *
 * @return array The users, each with id, name and label.
 */
function prepare_user_list( $p_user_id, $p_project_id = null, $p_access = ANYBODY ): array {
	$t_current_user = auth_get_current_user_id();

	if( null === $p_project_id ) {
		$p_project_id = helper_get_current_project();
	}

	if( $p_project_id === ALL_PROJECTS ) {
		$t_projects = user_get_accessible_projects( $t_current_user );

		# Get list of users having access level for all accessible projects
		$t_users = array();
		foreach( $t_projects as $t_project_id ) {
			$t_project_users_list = project_get_all_user_rows( $t_project_id, $p_access );
			# Do a 'smart' merge of the project's user list, into an
			# associative array (to remove duplicates)
			foreach( $t_project_users_list as $t_id => $t_user ) {
				$t_users[$t_id] = $t_user;
			}
			# Clear the array to release memory
			unset( $t_project_users_list );
		}
		unset( $t_projects );
	} else {
		$t_users = project_get_all_user_rows( $p_project_id, $p_access );
	}

	# Add the specified user ID to the list
	# If we have an array of user IDs, then we've been called from a filter
	# so don't add anything
	if( !is_array( $p_user_id ) &&
		$p_user_id != NO_USER &&
		!array_key_exists( $p_user_id, $t_users )
	) {
		$t_row = user_cache_row( $p_user_id, /* trigger_error */ false );
		if( $t_row === false ) {
			# User doesn't exist - create a dummy record for display purposes
			$t_name = user_get_name( $p_user_id );
			$t_row = array(
				'id' => $p_user_id,
				'username' => $t_name,
				'realname' => $t_name,
			);
		}
		$t_users[$p_user_id] = $t_row;
	}

	$t_display = array();
	$t_sort = array();

	foreach( $t_users as $t_user ) {
		$t_display[] = user_get_expanded_name_from_row( $t_user );
		$t_sort[] = user_get_name_for_sorting_from_row( $t_user );
	}

	array_multisort( $t_sort, SORT_ASC, SORT_STRING, $t_users, $t_display );
	unset( $t_sort );

	$t_list = array();
	foreach( $t_users as $t_index => $t_user ) {
		$t_list[] = array(
			'id' => (int)$t_user['id'],
			'name' => $t_user['username'],
			'label' => $t_display[$t_index],
		);
	}

	return $t_list;
}

/**
 * Prepares the list of values that the user has used in their profiles for
 * one of the profile fields.
 *
 * @param string       $p_field   The field: 'platform', 'os' or 'os_build'.
 * @param int|null $p_user_id The user id, or null for the current user.
 *
 * @return array The values, each with name, which is also the label.
 */
function prepare_profile_field_list( $p_field, $p_user_id = null ): array {
	$t_values = array();
	foreach( profile_get_field_all_for_user( $p_field, $p_user_id ) as $t_value ) {
		$t_values[] = array( 'name' => $t_value );
	}

	return $t_values;
}

/**
 * Prepares the list of tags that can be selected.
 *
 * @param int $p_bug_id The issue whose tags are left out, or 0 to list all.
 *
 * @return array The tags, each with id, name, which is also the label, and
 *               description.
 */
function prepare_tag_list( $p_bug_id = 0 ): array {
	$t_tags = array();
	foreach( tag_get_candidates_for_bug( $p_bug_id ) as $t_row ) {
		$t_tags[] = array(
			'id' => (int)$t_row['id'],
			'name' => $t_row['name'],
			'description' => $t_row['description'],
		);
	}

	return $t_tags;
}

/**
 * Prepares the list of relationship types.
 *
 * Each entry has the id and name of the type, as in other APIs, and the label
 * to display.
 *
 * @param bool $p_include_any  True to include an entry for any type.
 * @param bool $p_include_none True to include an entry for no relationship.
 *
 * @return array The types, each with id, name and label.
 */
function prepare_relationship_type_list( $p_include_any = false, $p_include_none = false ): array {
	global $g_relationships;

	$t_types = array();
	if( $p_include_any ) {
		$t_types[] = array(
			'id' => BUG_REL_ANY,
			'name' => 'any',
			'label' => '[' . lang_get( 'any' ) . ']',
		);
	}

	if( $p_include_none ) {
		$t_types[] = array(
			'id' => BUG_REL_NONE,
			'name' => 'none',
			'label' => '[' . lang_get( 'none' ) . ']',
		);
	}

	foreach( $g_relationships as $t_type => $t_relationship ) {
		$t_types[] = array(
			'id' => $t_type,
			'name' => relationship_get_name_for_api( $t_type ),
			'label' => lang_get( $t_relationship['#description'] ),
		);
	}

	return $t_types;
}
