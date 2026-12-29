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
 * Display advanced Bug update page
 *
 * @package MantisBT
 * @copyright Copyright 2000 - 2002  Kenzaburo Ito - kenito@300baud.org
 * @copyright Copyright 2002  MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 *
 * @uses core.php
 * @uses access_api.php
 * @uses authentication_api.php
 * @uses bug_api.php
 * @uses category_api.php
 * @uses config_api.php
 * @uses constant_inc.php
 * @uses custom_field_api.php
 * @uses datetimepicker_api.php
 * @uses error_api.php
 * @uses event_api.php
 * @uses form_api.php
 * @uses gpc_api.php
 * @uses helper_api.php
 * @uses html_api.php
 * @uses lang_api.php
 * @uses print_api.php
 * @uses string_api.php
 * @uses user_api.php
 *
 * Unhandled exceptions will be caught by the default error handler
 * @noinspection PhpUnhandledExceptionInspection
 */

use Mantis\Exceptions\ClientException;

require_once( 'core.php' );
require_api( 'access_api.php' );
require_api( 'authentication_api.php' );
require_api( 'bug_api.php' );
require_api( 'category_api.php' );
require_api( 'config_api.php' );
require_api( 'constant_inc.php' );
require_api( 'custom_field_api.php' );
require_api( 'error_api.php' );
require_api( 'event_api.php' );
require_api( 'form_api.php' );
require_api( 'gpc_api.php' );
require_api( 'helper_api.php' );
require_api( 'html_api.php' );
require_api( 'lang_api.php' );
require_api( 'print_api.php' );
require_api( 'string_api.php' );
require_api( 'user_api.php' );

require_css( 'status_config.php' );

$f_bug_id = gpc_get_int( 'bug_id' );
$f_reporter_edit = gpc_get_bool( 'reporter_edit' );

$t_command = new IssueUpdatePageCommand( array(
	'query' => array(
		'issue_id' => $f_bug_id,
		'reporter_edit' => $f_reporter_edit,
	)
) );

try {
	$t_result = $t_command->execute();
} catch( ClientException $e ) {
	# Unlike the error page, this one allows anonymous users to log in.
	if( ERROR_ACCESS_DENIED == $e->getCode() ) {
		access_denied();
	}
	throw $e;
}

$t_issue = $t_result['issue'];
$t_show = $t_result['show'];
$t_permissions = $t_result['permissions'];
$t_configs = $t_result['configs'];
$t_category_id = $t_result['defaults']['category'] ?? $t_issue['category']['id'] ?? 0;
$t_last_updated = strtotime( $t_issue['updated_at'] );

# The command restores the project override when done, so set it for the
# rest of the page, which is rendered in the context of the issue's project.
project_override( $t_issue['project']['id'] );

if( $t_show['due_date'] && $t_permissions['due_date_update'] ) {
	require_api( 'datetimepicker_api.php' );
}

$t_action_button_position = config_get( 'action_button_position' );
$t_top_buttons_enabled = $t_action_button_position == POSITION_TOP || $t_action_button_position == POSITION_BOTH;
$t_bottom_buttons_enabled = $t_action_button_position == POSITION_BOTTOM || $t_action_button_position == POSITION_BOTH;

layout_page_header( bug_format_summary( $f_bug_id, SUMMARY_CAPTION ) );

layout_page_begin();

?>
<div class="col-md-12 col-xs-12">
<div id="bug-update" class="form-container">
	<form id="update_bug_form" method="post" action="bug_update.php">
		<?php echo form_security_field( 'bug_update' ); ?>
		<input type="hidden" name="bug_id" value="<?php echo $f_bug_id ?>" />
        <input type="hidden" name="last_updated" value="<?php echo $t_last_updated ?>" />

		<div class="widget-box widget-color-blue2">
		<div class="widget-header widget-header-small">
			<h4 class="widget-title lighter">
				<?php print_icon( 'fa-comments', 'ace-icon' ); ?>
				<?php echo lang_get( 'updating_bug_advanced_title' ) ?>
			</h4>
			<div class="widget-toolbar no-border">
				<div class="widget-menu">
					<?php print_extra_small_button( string_get_bug_view_url( $f_bug_id ), lang_get( 'back_to_bug_link' ) ); ?>
				</div>
			</div>
		</div>
		<div class="widget-body">
		<div class="widget-main no-padding">
		<div class="table-responsive">
<?php
# Submit Button
if( $t_top_buttons_enabled ) {
?>
				<div class="widget-toolbox padding-8 clearfix">
					<input <?php echo helper_get_tab_index(); ?>
						type="submit" class="btn btn-primary btn-white btn-round"
						value="<?php echo lang_get( 'update_information_button' ); ?>" />
				</div>
<?php
}
?>
		<table class="table table-bordered table-condensed table-striped">
			<tbody>
<?php
event_signal( 'EVENT_UPDATE_BUG_FORM_TOP', array( $f_bug_id ) );

if( $t_show['id'] || $t_show['project'] || $t_show['category'] || $t_show['view_state'] || $t_show['created_at'] || $t_show['updated_at'] ) {
	#
	# Titles for Bug Id, Project Name, Category, View State, Date Submitted, Last Updated
	#

	echo '<tr>';
	echo '<td class="category">', $t_show['id'] ? lang_get( 'id' ) : '', '</td>';
	echo '<td class="category">', $t_show['project'] ? lang_get( 'email_project' ) : '', '</td>';
	echo '<td class="category">';
	if( $t_show['category'] ) {
		echo $t_configs['category_required'] ? '<span class="required">*</span> ' : '';
		echo '<label for="category_id">' . lang_get( 'category' ) . '</label>';
	}
	echo '</td>';
	echo '<td class="category">', $t_show['view_state'] ? '<label for="view_state">' . lang_get( 'view_status' ) . '</label>' : '', '</td>';
	echo '<td class="category">', $t_show['created_at'] ? lang_get( 'date_submitted' ) : '', '</td>';
	echo '<td class="category">', $t_show['updated_at'] ? lang_get( 'last_update' ) : '', '</td>';
	echo '</tr>';

	#
	# Values for Bug Id, Project Name, Category, View State, Date Submitted, Last Updated
	#

	echo '<tr>';

	# Bug ID
	echo '<td>', $t_show['id'] ? bug_format_id( $f_bug_id ) : '', '</td>';

	# Project Name
	echo '<td>', $t_show['project'] ? string_attribute( $t_issue['project']['name'] ) : '', '</td>';

	# Category
	echo '<td>';

	if( $t_show['category'] ) {
		if( !category_is_enabled( $t_category_id ) ) {
			print_icon( 'warning',
				'fa-status-box bigger-125 red',
				lang_get( 'category_disabled' )
			);
			echo "&nbsp;";
		}
		echo '<select ' . helper_get_tab_index()
			. ( $t_configs['category_required'] ? ' required' : '' )
			. ' id="category_id" name="category_id" class="input-sm">';
		if( $t_configs['category_required'] ) {
			echo '<option value="" disabled hidden';
			check_selected( $t_category_id, 0 );
			echo '>', string_attribute( lang_get( 'select_option' ) ), '</option>';
		} else {
			echo '<option value="0"';
			check_selected( $t_category_id, 0 );
			echo '>', lang_get( 'no_category' ), '</option>';
		}
		print_option_list( $t_configs['category'], $t_category_id );
		echo '</select>';
	}

	echo '</td>';

	# View State
	echo '<td>';

	if( $t_show['view_state'] && $t_permissions['view_state_update'] ) {
		echo '<select ' . helper_get_tab_index() . ' id="view_state" name="view_state" class="input-sm">';
		print_option_list( $t_configs['view_state'], $t_issue['view_state']['id'] );
		echo '</select>';
	} else if( $t_show['view_state'] ) {
		echo string_attribute( $t_issue['view_state']['label'] );
	}

	echo '</td>';

	# Date Submitted
	echo '<td>', $t_show['created_at'] ? date( config_get( 'normal_date_format' ), strtotime( $t_issue['created_at'] ) ) : '', '</td>';

	# Date Updated
	echo '<td>', $t_show['updated_at'] ? date( config_get( 'normal_date_format' ), $t_last_updated ) : '', '</td>';

	echo '</tr>';

	print_table_spacer( 6 );
}

#
# Reporter, Assigned To, Due Date
#

if( $t_show['reporter'] || $t_show['handler'] || $t_show['due_date'] ) {
	echo '<tr>';

	$t_spacer = 0;

	if( $t_show['reporter'] ) {
		# Reporter
		echo '<th class="category">';
		if( $f_reporter_edit ) echo '<label for="reporter_id">';
		echo lang_get( 'reporter' );
		if( $f_reporter_edit ) echo '</label>';
		echo '</th><td>';

		if( !$t_permissions['reporter_update'] ) {
			echo string_attribute( user_get_name( $t_issue['reporter']['id'] ) );
		} else {
			if( $f_reporter_edit ) {
				echo '<select ' . helper_get_tab_index() . ' id="reporter_id" name="reporter_id">';
				print_option_list( $t_configs['reporters'], $t_issue['reporter']['id'] );
				echo '</select>';
			} else {
				echo string_attribute( user_get_name( $t_issue['reporter']['id'] ) );
				echo ' [<a href="#reporter_edit" class="click-url" data-url="' . string_get_bug_update_url( $f_bug_id ) . '&amp;reporter_edit=true">' . lang_get( 'edit' ) . '</a>]';
			}
		}
		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	if ( $t_show['handler'] ) {
		# Assigned To
		echo '<th class="category"><label for="handler_id">' . lang_get( 'assigned_to' ) . '</label></th>';
		echo '<td>';

		if( $t_permissions['handler_update'] ) {
			echo '<select ' . helper_get_tab_index() . ' id="handler_id" name="handler_id" class="input-sm">';
			echo '<option value="0">&nbsp;</option>';
			print_option_list( $t_configs['handlers'], $t_issue['handler']['id'] ?? NO_USER );
			echo '</select>';
		} else if( isset( $t_issue['handler'] ) ) {
			echo string_attribute( user_get_name( $t_issue['handler']['id'] ) );
		}

		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	if( $t_show['due_date'] ) {
		# Due Date
		echo '<th class="category"><label for="due_date">' . lang_get( 'due_date' ) . '</label></th>';

		if( isset( $t_issue['overdue'] ) ) {
			echo '<td class="due-', $t_issue['overdue'], '">';
		} else {
			echo '<td>';
		}

		$t_date_format = config_get( $t_permissions['due_date_update'] ? 'normal_date_format' : 'short_date_format' );
		$t_date_to_display = isset( $t_issue['due_date'] ) ? date( $t_date_format, strtotime( $t_issue['due_date'] ) ) : '';
		if( $t_permissions['due_date_update'] ) {
			datetimepicker_print( $t_date_to_display, 'due_date' );
		} else {
			echo $t_date_to_display;
		}

		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	# spacer
	if( $t_spacer > 0 ) {
		echo '<td colspan="', $t_spacer, '">&#160;</td>';
	}
	echo '</tr>';
}

#
# Priority, Severity, Reproducibility
#

if( $t_show['priority'] || $t_show['severity'] || $t_show['reproducibility'] ) {
	echo '<tr>';

	$t_spacer = 0;

	if( $t_show['priority'] ) {
		# Priority
		echo '<th class="category"><label for="priority">' . lang_get( 'priority' ) . '</label></th>';
		echo '<td><select ' . helper_get_tab_index() . ' id="priority" name="priority" class="input-sm">';
		print_option_list( $t_configs['priority'], $t_issue['priority']['id'] );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	if( $t_show['severity'] ) {
		# Severity
		echo '<th class="category"><label for="severity">' . lang_get( 'severity' ) . '</label></th>';
		echo '<td><select ' . helper_get_tab_index() . ' id="severity" name="severity" class="input-sm">';
		print_option_list( $t_configs['severity'], $t_issue['severity']['id'] );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	if( $t_show['reproducibility'] ) {
		# Reproducibility
		echo '<th class="category"><label for="reproducibility">' . lang_get( 'reproducibility' ) . '</label></th>';
		echo '<td><select ' . helper_get_tab_index() . ' id="reproducibility" name="reproducibility" class="input-sm">';
		print_option_list( $t_configs['reproducibility'], $t_issue['reproducibility']['id'] );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	# spacer
	if( $t_spacer > 0 ) {
		echo '<td colspan="', $t_spacer, '">&#160;</td>';
	}

	echo '</tr>';
}

#
# Status, Resolution
#

if( $t_show['status'] || $t_show['resolution'] ) {
	echo '<tr>';

	$t_spacer = 2;

	if( $t_show['status'] ) {
		# Status
		echo '<th class="category"><label for="status">' . lang_get( 'status' ) . '</label></th>';

		# choose color based on status
		$t_status_css = html_get_status_css_fg( $t_issue['status']['id'] );

		echo '<td class="bug-status">';
		print_icon( 'fa-square', 'fa-status-box ' . $t_status_css );
		echo '&nbsp;';
		if( count( $t_configs['status'] ) > 1 ) {
			echo '<select ' . helper_get_tab_index() . ' id="status" name="status" class="input-sm">';
			print_option_list( $t_configs['status'], $t_issue['status']['id'] );
			echo '</select>';
		} else {
			echo string_attribute( $t_configs['status'][0]['label'] );
		}
		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	if( $t_show['resolution'] ) {
		# Resolution
		echo '<th class="category"><label for="resolution">' . lang_get( 'resolution' ) . '</label></th>';
		echo '<td><select ' . helper_get_tab_index() . ' id="resolution" name="resolution" class="input-sm">';
		print_option_list( $t_configs['resolution'], $t_issue['resolution']['id'] );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	# spacer
	if( $t_spacer > 0 ) {
		echo '<td colspan="', $t_spacer, '">&#160;</td>';
	}

	echo '</tr>';
}

#
# Projection, ETA
#

if( $t_show['projection'] || $t_show['eta'] ) {
	echo '<tr>';

	$t_spacer = 2;

	if( $t_show['projection'] ) {
		# Projection
		echo '<th class="category"><label for="projection">' . lang_get( 'projection' ) . '</label></th>';
		echo '<td><select ' . helper_get_tab_index() . ' id="projection" name="projection" class="input-sm">';
		print_option_list( $t_configs['projection'], $t_issue['projection']['id'] );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	# ETA
	if( $t_show['eta'] ) {
		echo '<th class="category"><label for="eta">' . lang_get( 'eta' ) . '</label></th>';
		echo '<td><select ' . helper_get_tab_index() . ' id="eta" name="eta" class="input-sm">';
		print_option_list( $t_configs['eta'], $t_issue['eta']['id'] );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	# spacer
	echo '<td colspan="', $t_spacer, '">&#160;</td>';

	echo '</tr>';
}

#
# Platform, OS, OS Version
#

if( $t_show['platform'] || $t_show['os'] || $t_show['os_build'] ) {
	echo '<tr>';

	$t_spacer = 0;

	if( $t_show['platform'] ) {
		# Platform
		echo '<th class="category"><label for="platform">' . lang_get( 'platform' ) . '</label></th>';
		echo '<td>';

		if( !$t_configs['profile_freetext'] ) {
			echo '<select ' . helper_get_tab_index() . ' id="platform" name="platform" class="input-sm"><option value=""></option>';
			print_option_list( $t_configs['platform'], $t_issue['platform'] ?? '', 'name' );
			echo '</select>';
		} else {
			echo '<input type="text" id="platform" name="platform" class="typeahead input-sm" autocomplete = "off" size="16" maxlength="32" tabindex="' . helper_get_tab_index_value() . '" value="' . string_attribute( $t_issue['platform'] ?? '' ) . '" />';
		}

		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	if( $t_show['os'] ) {
		# Operating System
		echo '<th class="category"><label for="os">' . lang_get( 'os' ) . '</label></th>';
		echo '<td>';

		if( !$t_configs['profile_freetext'] ) {
			echo '<select ' . helper_get_tab_index() . ' id="os" name="os" class="input-sm"><option value=""></option>';
			print_option_list( $t_configs['os'], $t_issue['os'] ?? '', 'name' );
			echo '</select>';
		} else {
			echo '<input type="text" id="os" name="os" class="typeahead input-sm" autocomplete = "off" size="16" maxlength="32" tabindex="' . helper_get_tab_index_value() . '" value="' . string_attribute( $t_issue['os'] ?? '' ) . '" />';
		}

		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	if( $t_show['os_build'] ) {
		# OS Version
		echo '<th class="category"><label for="os_build">' . lang_get( 'os_build' ) . '</label></th>';
		echo '<td>';

		if( !$t_configs['profile_freetext'] ) {
			echo '<select ' . helper_get_tab_index() . ' id="os_build" name="os_build" class="input-sm"><option value=""></option>';
			print_option_list( $t_configs['os_build'], $t_issue['os_build'] ?? '', 'name' );
			echo '</select>';
		} else {
			echo '<input type="text" id="os_build" name="os_build" class="typeahead input-sm" autocomplete = "off" size="16" maxlength="16" tabindex="' . helper_get_tab_index_value() . '" value="' . string_attribute( $t_issue['os_build'] ?? '' ) . '" />';
		}

		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	# spacer
	if( $t_spacer > 0 ) {
		echo '<td colspan="', $t_spacer, '">&#160;</td>';
	}

	echo '</tr>';
}

#
# Product Version, Product Build
#

if( $t_show['version'] || $t_show['product_build'] ) {
	echo '<tr>';

	$t_spacer = 2;

	# Product Version  or Product Build, if version is suppressed
	if( $t_show['version'] ) {
		echo '<th class="category"><label for="version">' . lang_get( 'product_version' ) . '</label></th>';
		echo '<td>', '<select ', helper_get_tab_index(), ' id="version" name="version" class="input-sm">';
		echo '<option value="">&nbsp;</option>';
		print_option_list( $t_configs['version'], $t_issue['version']['name'] ?? '', 'name' );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	if( $t_show['product_build'] ) {
		echo '<th class="category"><label for="build">' . lang_get( 'product_build' ) . '</label></th>';
		echo '<td>';
		echo '<input type="text" id="build" name="build" class="input-sm" size="16" maxlength="32" ' . helper_get_tab_index() . ' value="' . string_attribute( $t_issue['build'] ?? '' ) . '" />';
		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	# spacer
	echo '<td colspan="', $t_spacer, '">&#160;</td>';

	echo '</tr>';
}

#
# Target Version, Fixed in Version
#

if( $t_show['target_version'] || $t_show['fixed_in_version'] ) {
	echo '<tr>';

	$t_spacer = 2;

	# Target Version
	if( $t_show['target_version'] ) {
		echo '<th class="category"><label for="target_version">' . lang_get( 'target_version' ) . '</label></th>';
		echo '<td><select ' . helper_get_tab_index() . ' id="target_version" name="target_version" class="input-sm">';
		echo '<option value="">&nbsp;</option>';
		print_option_list( $t_configs['target_version'], $t_issue['target_version']['name'] ?? '', 'name' );
		echo '</select></td>';
	} else {
		$t_spacer += 2;
	}

	# Fixed in Version
	if( $t_show['fixed_in_version'] ) {
		echo '<th class="category"><label for="fixed_in_version">' . lang_get( 'fixed_in_version' ) . '</label></th>';
		echo '<td>';
		echo '<select ' . helper_get_tab_index() . ' id="fixed_in_version" name="fixed_in_version" class="input-sm">';
		echo '<option value="">&nbsp;</option>';
		print_option_list( $t_configs['fixed_in_version'], $t_issue['fixed_in_version']['name'] ?? '', 'name' );
		echo '</select>';
		echo '</td>';
	} else {
		$t_spacer += 2;
	}

	# spacer
	echo '<td colspan="', $t_spacer, '">&#160;</td>';

	echo '</tr>';
}

event_signal( 'EVENT_UPDATE_BUG_FORM', array( $f_bug_id ) );

print_table_spacer( 6 );

# Summary
if( $t_show['summary'] ) {
	echo '<tr>';
	echo '<th class="category">';
	echo '<span class="required">*</span> ';
	echo '<label for="summary">' . lang_get( 'summary' ) . '</label>';
	echo '</th>';
	echo '<td colspan="5">';
	echo '<input ', helper_get_tab_index(),
		' type="text" required id="summary" name="summary" size="105" maxlength="128" value="',
		string_attribute( $t_issue['summary'] ), '" />';
	echo '</td></tr>';
}

# Description
if( $t_show['description'] ) {
	echo '<tr>';
	echo '<th class="category">';
	echo '<span class="required">*</span> ';
	echo '<label for="description">' . lang_get( 'description' ) . '</label>';
	echo '</th>';
	echo '<td colspan="5">';
	echo '<textarea class="form-control" required ', helper_get_tab_index(),
		' cols="80" rows="10"',
		' maxlength="' . $t_configs['max_textarea_length'] . '"',
		' id="description" name="description">', "\n",
		string_textarea( $t_issue['description'] ), '</textarea>';
	echo '</td></tr>';
}

# Steps to Reproduce
if( $t_show['steps_to_reproduce'] ) {
	echo '<tr>';
	echo '<th class="category"><label for="steps_to_reproduce">' . lang_get( 'steps_to_reproduce' ) . '</label></th>';
	echo '<td colspan="5">';
	echo '<textarea class="form-control" ', helper_get_tab_index(),
		' cols="80" rows="10"',
		' maxlength="' . $t_configs['max_textarea_length'] . '"',
		' id="steps_to_reproduce" name="steps_to_reproduce">', "\n",
		string_textarea( $t_issue['steps_to_reproduce'] ?? '' ), '</textarea>';
	echo '</td></tr>';
}

# Additional Information
if( $t_show['additional_information'] ) {
	echo '<tr>';
	echo '<th class="category"><label for="additional_information">' . lang_get( 'additional_information' ) . '</label></th>';
	echo '<td colspan="5">';
	echo '<textarea class="form-control" ', helper_get_tab_index(),
		' cols="80" rows="10"',
		' maxlength="' . $t_configs['max_textarea_length'] . '"',
		' id="additional_information" name="additional_information">', "\n",
		string_textarea( $t_issue['additional_information'] ?? '' ), '</textarea>';
	echo '</td></tr>';
}

print_table_spacer( 6 );

# Custom Fields
foreach( $t_configs['custom_fields'] as $t_def ) {
	$t_required_class = $t_def['require_update'] ? ' class="required" ' : '';

	if( $t_def['type'] != CUSTOM_FIELD_TYPE_RADIO && $t_def['type'] != CUSTOM_FIELD_TYPE_CHECKBOX ) {
		$t_label_for = ' for="custom_field_' . string_attribute( $t_def['id'] ) . '" ';
	} else {
		$t_label_for = '';
	}

	echo '<tr>';
	echo '<td class="category">';
	echo '<label', $t_required_class, $t_label_for, '>';
	echo '<span>', string_attribute( lang_get_defaulted( $t_def['name'] ) ), '</span>';
	echo '</label>';
	echo '</td><td colspan="5">';
	print_custom_field_input( $t_def, $f_bug_id, $t_def['require_update'] );
	echo '</td></tr>';
}

if( $t_configs['custom_fields'] ) {
	print_table_spacer( 6 );
}

if( $t_permissions['note_add'] ) {
	# Bugnote Text Box
	$t_bugnote_class = $t_configs['note_private'] ? 'form-control bugnote-private' : 'form-control';

	echo '<tr>';
	echo '<th class="category"><label for="bugnote_text">' . lang_get( 'add_bugnote_title' ) . '</label></th>';
	echo '<td colspan="5"><textarea ', helper_get_tab_index(),
		' id="bugnote_text" name="bugnote_text" class="', $t_bugnote_class,
		'" cols="80" rows="7"',
		' maxlength="' . $t_configs['max_textarea_length'] . '">',
		'</textarea></td></tr>';

	# Bugnote Private Checkbox (if permitted)
	if( $t_show['note_private'] ) {
		echo '<tr>';
		echo '<th class="category">' . lang_get( 'private' ) . '</th>';
		echo '<td colspan="5">';

		if( $t_permissions['note_set_view_state'] ) {
			echo '<label>';
			echo '<input ', helper_get_tab_index(), ' type="checkbox" class="ace" id="private" name="private" ', check_checked( $t_configs['note_private'] ), ' />';
			echo '<span class="lbl"></span>';
			echo '</label>';
		} else {
			echo get_enum_element( 'view_state', $t_configs['note_private'] ? VS_PRIVATE : VS_PUBLIC );
		}

		echo '</td></tr>';
	}

	# Time Tracking (if permitted)
	if( $t_permissions['time_tracking_edit'] ) {
		echo '<tr>';
		echo '<th class="category"><label for="time_tracking">' . lang_get( 'time_tracking' ) . '</label></th>';
		echo '<td colspan="5"><input type="text" id="time_tracking" name="time_tracking" class="input-sm"',
			helper_get_tab_index(), 'size="5" placeholder="hh:mm" /></td></tr>';
	}

	event_signal( 'EVENT_BUGNOTE_ADD_FORM', array( $f_bug_id ) );
}
?>
</tbody>
</table>
</div>
</div>
</div>
<?php
# Submit Button
if( $t_bottom_buttons_enabled ) {
?>
	<div class="widget-toolbox padding-8 clearfix">
		<input <?php echo helper_get_tab_index(); ?>
			type="submit" class="btn btn-primary btn-white btn-round"
			value="<?php echo lang_get( 'update_information_button' ); ?>" />
	</div>
<?php
}
?>

</div>
</form>
</div>
</div>

<?php
define( 'BUGNOTE_VIEW_INC_ALLOW', true );
include( __DIR__ . '/bugnote_view_inc.php' );
layout_page_end();
