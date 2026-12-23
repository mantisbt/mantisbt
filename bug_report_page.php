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
 * This file POSTs data to report_bug.php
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
 * @uses collapse_api.php
 * @uses config_api.php
 * @uses constant_inc.php
 * @uses custom_field_api.php
 * @uses datetimepicker_api.ph
 * @uses dropzone_api.php
 * @uses error_api.php
 * @uses event_api.php
 * @uses form_api.php
 * @uses gpc_api.php
 * @uses helper_api.php
 * @uses html_api.php
 * @uses lang_api.php
 * @uses print_api.php
 * @uses project_api.php
 * @uses relationship_api.php
 * @uses string_api.php
 * @uses utility_api.php
 *
 * Unhandled exceptions will be caught by the default error handler
 * @noinspection PhpUnhandledExceptionInspection
 */

require_once( 'core.php' );
require_api( 'access_api.php' );
require_api( 'authentication_api.php' );
require_api( 'bug_api.php' );
require_api( 'collapse_api.php' );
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
require_api( 'project_api.php' );
require_api( 'relationship_api.php' );
require_api( 'string_api.php' );
require_api( 'utility_api.php' );

$f_master_bug_id = gpc_get_int( 'm_id', 0 );
$f_report_stay = gpc_get_bool( 'report_stay', false );
$f_copy_notes_from_parent = gpc_get_bool( 'copy_notes_from_parent', false );
$f_copy_attachments_from_parent = gpc_get_bool( 'copy_attachments_from_parent', false );

$t_query = array();

if( $f_master_bug_id > 0 ) {
	# The issue is cloned into the project it belongs to.
	$t_query['clone_issue_id'] = $f_master_bug_id;
} else {
	# Get Project Id and set it as current
	$t_current_project = helper_get_current_project();
	$t_project_id = gpc_get_int( 'project_id', $t_current_project );

	# If all projects, use default project if set
	$t_default_project = user_pref_get_pref( auth_get_current_user_id(), 'default_project' );
	if( ALL_PROJECTS == $t_project_id && ALL_PROJECTS != $t_default_project ) {
		$t_project_id = $t_default_project;
	}

	# Check for bug report threshold
	if( !access_has_project_level( config_get( 'report_bug_threshold' ) ) ) {
		# If can't report on current project, show project selector if there is any other allowed project
		access_ensure_any_project_level( 'report_bug_threshold' );
		print_header_redirect( 'login_select_proj_page.php?ref=bug_report_page.php' );
	}

	if( ( ALL_PROJECTS == $t_project_id || project_exists( $t_project_id ) )
		&& $t_project_id != $t_current_project
		&& project_enabled( $t_project_id ) ) {
		helper_set_current_project( $t_project_id );
		# Reloading the page is required so that the project browser
		# reflects the new current project
		print_header_redirect( $_SERVER['REQUEST_URI'], false, true );
	}

	# New issues cannot be reported for the 'All Project' selection
	if( ALL_PROJECTS == $t_current_project ) {
		print_header_redirect( 'login_select_proj_page.php?ref=bug_report_page.php' );
	}

	$t_query['project_id'] = $t_current_project;

	# The form can be prefilled via the request, e.g. when reporting more issues.
	$t_prefill_strings = array(
		'build', 'platform', 'os', 'os_build', 'product_version',
		'target_version', 'summary', 'description', 'steps_to_reproduce',
		'additional_info', 'due_date'
	);
	foreach( $t_prefill_strings as $t_field ) {
		if( gpc_isset( $t_field ) ) {
			$t_query[$t_field] = gpc_get_string( $t_field );
		}
	}

	$t_prefill_ints = array(
		'profile_id', 'handler_id', 'category_id', 'reproducibility', 'eta',
		'severity', 'priority', 'view_state'
	);
	foreach( $t_prefill_ints as $t_field ) {
		if( gpc_isset( $t_field ) ) {
			$t_query[$t_field] = gpc_get_int( $t_field );
		}
	}
}

$t_command = new IssueAddPageCommand( array( 'query' => $t_query ) );
$t_result = $t_command->execute();

$t_project_id = $t_result['project_id'];
$t_changed_project = $t_result['project_changed'];
$t_show = $t_result['show'];
$t_configs = $t_result['configs'];
$t_defaults = $t_result['defaults'];

# The command restores the project override when done, so set it for the
# rest of the page, which is rendered in the context of the project the
# issue is reported to.
project_override( $t_project_id );

if( $t_show['due_date'] ) {
	require_api( 'datetimepicker_api.php' );
}
if( $t_show['attachments'] ) {
	require_api( 'dropzone_api.php' );
}

# don't index bug report page
html_robots_noindex();

layout_page_header( lang_get( 'report_bug_link' ) );

layout_page_begin( __FILE__ );

$t_form_encoding = '';
if( $t_show['attachments'] ) {
	$t_form_encoding = 'enctype="multipart/form-data"';
}
?>
<div class="col-md-12 col-xs-12">
<form id="report_bug_form"
	method="post" <?php echo $t_form_encoding; ?>
	action="bug_report.php">
<?php echo form_security_field( 'bug_report' ) ?>
<input type="hidden" name="m_id" value="<?php echo $f_master_bug_id ?>" />
<input type="hidden" name="project_id" value="<?php echo $t_project_id ?>" />
<div class="widget-box widget-color-blue2">
	<div class="widget-header widget-header-small">
		<h4 class="widget-title lighter">
				<?php print_icon( 'fa-edit', 'ace-icon' ); ?>
				<?php echo lang_get( 'enter_report_details_title' ) ?>
		</h4>
	</div>
<div class="widget-body dz-clickable">
<div class="widget-main no-padding">
<div class="table-responsive">
<table class="table table-bordered table-condensed">
<?php
	event_signal( 'EVENT_REPORT_BUG_FORM_TOP', array( $t_project_id ) );

	if( $t_show['category'] ) {
?>
	<tr>
		<th class="category width-30">
			<?php echo $t_configs['category_required'] ? '<span class="required">*</span> ' : ''; ?>
			<label for="category_id">
				<?php print_documentation_link( 'category' ); ?>
			</label>
		</th>
		<td>
			<?php if( $t_changed_project ) {
				echo '['
					. string_html_specialchars( project_get_field( $t_project_id, 'name' ) )
					. '] ';
			} ?>
			<select id="category_id" name="category_id" class="autofocus input-sm" <?php
				echo helper_get_tab_index();
				echo $t_configs['category_required'] ? ' required' : '';
			?>>
				<?php if( $t_configs['category_required'] ) { ?>
				<option value="" disabled hidden<?php check_selected( $t_defaults['category_id'], 0 ) ?>><?php echo string_attribute( lang_get( 'select_option' ) ) ?></option>
				<?php } else { ?>
				<option value="0"<?php check_selected( $t_defaults['category_id'], 0 ) ?>><?php echo lang_get( 'no_category' ) ?></option>
				<?php } ?>
				<?php print_option_list( $t_configs['category'], $t_defaults['category_id'] ) ?>
			</select>
		</td>
	</tr>
<?php
	}

	if( $t_show['reproducibility'] ) {
?>

	<tr>
		<th class="category">
			<label for="reproducibility"><?php print_documentation_link( 'reproducibility' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="reproducibility" name="reproducibility" class="input-sm">
				<?php print_option_list( $t_configs['reproducibility'], $t_defaults['reproducibility'] ) ?>
			</select>
		</td>
	</tr>
<?php
	}

	if( $t_show['eta'] ) {
?>

	<tr>
		<th class="category">
			<label for="eta"><?php print_documentation_link( 'eta' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="eta" name="eta" class="input-sm">
				<?php print_option_list( $t_configs['eta'], $t_defaults['eta'] ) ?>
			</select>
		</td>
	</tr>
<?php
	}

	if( $t_show['severity'] ) {
?>
	<tr>
		<th class="category">
			<label for="severity"><?php print_documentation_link( 'severity' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="severity" name="severity" class="input-sm">
				<?php print_option_list( $t_configs['severity'], $t_defaults['severity'] ) ?>
			</select>
		</td>
	</tr>
<?php
	}

	if( $t_show['priority'] ) {
?>
	<tr>
		<th class="category">
			<label for="priority"><?php print_documentation_link( 'priority' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="priority" name="priority" class="input-sm">
				<?php print_option_list( $t_configs['priority'], $t_defaults['priority'] ) ?>
			</select>
		</td>
	</tr>
<?php
	}

	if( $t_show['due_date'] ) {
?>
	<tr>
		<th class="category">
			<label for="due_date"><?php print_documentation_link( 'due_date' ) ?></label>
		</th>
		<td>
			<?php datetimepicker_print( $t_defaults['due_date'], 'due_date' ) ?>
		</td>
	</tr>
<?php } ?>
<?php if( $t_show['platform'] || $t_show['os'] || $t_show['os_build'] ) { ?>
	<tr>
		<th class="category">
			<?php if( $t_show['profile_select'] ) { ?>
			<label for="profile_id"><?php echo lang_get( 'select_profile' ); ?></label>
			<?php }?>
		</th>
		<td>
			<?php if( $t_show['profile_select'] ) { ?>
				<!--suppress HtmlFormInputWithoutLabel -->
				<select <?php echo helper_get_tab_index() ?> id="profile_id" name="profile_id" class="input-sm">
					<option value=""><?php echo lang_get( 'select_option' ) ?></option>
					<?php print_option_list( $t_configs['profiles'], $t_defaults['profile_id'] ) ?>
				</select>
			<?php } ?>
			<?php collapse_open( 'profile' ); ?>
			<?php echo lang_get( 'or_fill_in' ); collapse_icon( 'profile' ); ?>
			<table class="table-bordered table-condensed">
				<tr>
					<th class="category width-30">
						<label for="platform"><?php echo lang_get( 'platform' ) ?></label>
					</th>
					<td>
						<?php if( !$t_configs['profile_freetext'] ) { ?>
						<select id="platform" name="platform" class="input-sm">
							<option value=""></option>
							<?php print_option_list( $t_configs['platform'], $t_defaults['platform'], 'name' ); ?>
						</select>
						<?php
							} else {
								echo '<input type="text" id="platform" name="platform" class="typeahead input-sm" autocomplete = "off" size="32" maxlength="32" tabindex="' . helper_get_tab_index_value() . '" value="' . string_attribute( $t_defaults['platform'] ) . '" />';
							}
						?>
					</td>
				</tr>
				<tr>
					<th class="category">
						<label for="os"><?php echo lang_get( 'os' ) ?></label>
					</th>
					<td>
						<?php if( !$t_configs['profile_freetext'] ) { ?>
						<select id="os" name="os" class="input-sm">
							<option value=""></option>
							<?php print_option_list( $t_configs['os'], $t_defaults['os'], 'name' ); ?>
						</select>
						<?php
							} else {
								echo '<input type="text" id="os" name="os" class="typeahead input-sm" autocomplete = "off" size="32" maxlength="32" tabindex="' . helper_get_tab_index_value() . '" value="' . string_attribute( $t_defaults['os'] ) . '" />';
							}
						?>
					</td>
				</tr>
				<tr>
					<th class="category">
						<label for="os_build"><?php echo lang_get( 'os_build' ) ?></label>
					</th>
					<td>
						<?php
							if( !$t_configs['profile_freetext'] ) {
						?>
						<select id="os_build" name="os_build" class="input-sm">
							<option value=""></option>
								<?php print_option_list( $t_configs['os_build'], $t_defaults['os_build'], 'name' ); ?>
							</select>
						<?php
							} else {
								echo '<input type="text" id="os_build" name="os_build" class="typeahead input-sm" autocomplete = "off" size="16" maxlength="16" tabindex="' . helper_get_tab_index_value() . '" value="' . string_attribute( $t_defaults['os_build'] ) . '" />';
							}
						?>
					</td>
				</tr>
			</table>
			<?php collapse_closed( 'profile' ); ?>
			<?php echo lang_get( 'or_fill_in' ); collapse_icon( 'profile' ); ?>
			<?php collapse_end( 'profile' ); ?>
		</td>
	</tr>
<?php } ?>
<?php
	if( $t_show['product_version'] ) {
?>
	<tr>
		<th class="category">
			<label for="product_version"><?php echo lang_get( 'product_version' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="product_version" name="product_version" class="input-sm">
				<option value="">&nbsp;</option>
				<?php print_option_list( $t_configs['product_version'], $t_defaults['product_version'], 'name' ) ?>
			</select>
		</td>
	</tr>
<?php
	}
?>
<?php if( $t_show['product_build'] ) { ?>
	<tr>
		<th class="category">
			<label for="build"><?php echo lang_get( 'product_build' ) ?></label>
		</th>
		<td>
			<input <?php echo helper_get_tab_index() ?> type="text" id="build" name="build" size="32" maxlength="32" value="<?php echo string_attribute( $t_defaults['build'] ) ?>" />
		</td>
	</tr>
<?php } ?>

<?php if( $t_show['handler'] ) { ?>
	<tr>
		<th class="category">
			<label for="handler_id"><?php echo lang_get( 'assign_to' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="handler_id" name="handler_id" class="input-sm">
				<option value="0" selected="selected">&nbsp;</option>
				<?php print_option_list( $t_configs['handler'], $t_defaults['handler_id'] ) ?>
			</select>
		</td>
	</tr>
<?php } ?>

<?php if( $t_show['monitors'] ) { ?>
	<tr>
		<th class="category">
			<label for="monitors"><?php echo lang_get( 'monitored_by' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="monitors" name="monitors[]" class="input-sm" multiple>
				<?php print_option_list( $t_configs['monitors'], NO_USER ) ?>
			</select>
		</td>
	</tr>
<?php } ?>

<?php if( $t_show['status'] ) { ?>
	<tr>
		<th class="category">
			<label for="status"><?php echo lang_get( 'status' ) ?></label>
		</th>
		<td>
			<select id="status" <?php echo helper_get_tab_index() ?> name="status" class="input-sm">
			<?php print_option_list( $t_configs['status'], $t_defaults['status'] ) ?>
			</select>
		</td>
	</tr>
<?php } ?>

<?php if( $t_show['resolution'] ) { ?>
	<tr>
		<th class="category">
			<label for="resolution"><?php echo lang_get( 'resolution' ) ?></label>
		</th>
		<td>
			<select id="resolution" <?php echo helper_get_tab_index() ?> name="resolution" class="input-sm">
				<?php
				print_option_list( $t_configs['resolution'], $t_defaults['resolution'] );
				?>
			</select>
		</td>
	</tr>
<?php } ?>

<?php # Target Version (if permissions allow)
	if( $t_show['target_version'] ) { ?>
	<tr>
		<th class="category">
			<label for="target_version"><?php echo lang_get( 'target_version' ) ?></label>
		</th>
		<td>
			<select <?php echo helper_get_tab_index() ?> id="target_version" name="target_version" class="input-sm">
				<option value="">&nbsp;</option>
				<?php print_option_list( $t_configs['target_version'], $t_defaults['target_version'], 'name' ) ?>
			</select>
		</td>
	</tr>
<?php } ?>
<?php event_signal( 'EVENT_REPORT_BUG_FORM', array( $t_project_id ) ) ?>
	<tr>
		<th class="category">
			<span class="required">*</span>
			<label for="summary"><?php print_documentation_link( 'summary' ) ?></label>
		</th>
		<td>
			<input <?php echo helper_get_tab_index() ?> type="text" id="summary" name="summary" size="105" maxlength="128" value="<?php echo string_attribute( $t_defaults['summary'] ) ?>" required />
		</td>
	</tr>
	<tr>
		<th class="category">
			<span class="required">*</span>
			<label for="description"><?php print_documentation_link( 'description' ) ?></label>
		</th>
		<td>
			<?php # Newline after opening textarea tag is intentional, see #25839 ?>
			<textarea id="description" name="description" required
					  class="form-control" <?php echo helper_get_tab_index() ?>
					  cols="80" rows="10"
					  maxlength="<?php echo $t_configs['max_textarea_length'] ?>"
			>
<?php echo string_textarea( $t_defaults['description'] ) ?>
</textarea>
		</td>
	</tr>

<?php if( $t_show['steps_to_reproduce'] ) { ?>
		<tr>
			<th class="category">
				<label for="steps_to_reproduce"><?php print_documentation_link( 'steps_to_reproduce' ) ?></label>
			</th>
			<td>
				<?php # Newline after opening textarea tag is intentional, see #25839 ?>
				<textarea id="steps_to_reproduce" name="steps_to_reproduce"
						  class="form-control" <?php echo helper_get_tab_index() ?>
						  cols="80" rows="10"
						  maxlength="<?php echo $t_configs['max_textarea_length'] ?>"
				>
<?php echo string_textarea( $t_defaults['steps_to_reproduce'] ) ?>
</textarea>
			</td>
		</tr>
<?php } ?>

<?php if( $t_show['additional_info'] ) { ?>
	<tr>
		<th class="category">
			<label for="additional_info"><?php print_documentation_link( 'additional_information' ) ?></label>
		</th>
		<td>
			<?php # Newline after opening textarea tag is intentional, see #25839 ?>
			<textarea id="additional_info" name="additional_info"
					  class="form-control" <?php echo helper_get_tab_index() ?>
					  cols="80" rows="10"
					  maxlength="<?php echo $t_configs['max_textarea_length'] ?>"
			>
<?php echo string_textarea( $t_defaults['additional_info'] ) ?>
</textarea>
		</td>
	</tr>
<?php } ?>
<?php if( $t_show['tags'] ) { ?>
	<tr>
		<th class="category">
			<label for="tag_string"><?php echo lang_get( 'tag_attach_long' ) ?></label>
		</th>
		<td>
			<?php print_tag_input( 0, $t_defaults['tag_string'] ) ?>
		</td>
	</tr>
<?php
	}

	foreach( $t_configs['custom_fields'] as $t_def ) {
?>
	<tr>
		<th class="category">
			<?php if( $t_def['require_report'] ) {?><span class="required">*</span><?php } ?>
			<?php if( $t_def['type'] != CUSTOM_FIELD_TYPE_RADIO && $t_def['type'] != CUSTOM_FIELD_TYPE_CHECKBOX ) { ?>
				<label for="custom_field_<?php echo string_attribute( $t_def['id'] ) ?>">
					<?php echo string_attribute( lang_get_defaulted( $t_def['name'] ) ) ?>
				</label>
			<?php } else { echo string_attribute( lang_get_defaulted( $t_def['name'] ) ); } ?>
		</th>
		<td>
			<?php print_custom_field_input( $t_def, ( $f_master_bug_id === 0 ) ? null : $f_master_bug_id, $t_def['require_report'] ) ?>
		</td>
	</tr>
<?php
	} # foreach( $t_configs['custom_fields'] as $t_def )
?>
<?php
	# File Upload (if enabled)
	if( $t_show['attachments'] ) {
?>
	<tr>
		<th class="category">
			<label for="ufile[]"><?php echo lang_get( $t_configs['attach_max_file_count'] == 1 ? 'upload_file' : 'upload_files' ) ?></label>
			<br />
			<?php print_max_filesize( $t_configs['attach_max_file_size'] ) ?>
		</th>
		<td>
			<?php dropzone_print() ?>
		</td>
	</tr>

<?php
	}

	if( $t_show['view_state'] ) {
?>
	<tr>
		<th class="category">
			<?php echo lang_get( 'view_status' ) ?>
		</th>
		<td>
			<label>
				<input <?php echo helper_get_tab_index() ?> type="radio" class="ace" name="view_state" value="<?php echo VS_PUBLIC ?>" <?php check_checked( $t_defaults['view_state'], VS_PUBLIC ) ?> />
				<span class="lbl padding-6"><?php echo lang_get( 'public' ) ?></span>
			</label>
			&#160;&#160;&#160;&#160;
			<label>
				<input <?php echo helper_get_tab_index() ?> type="radio" class="ace" name="view_state" value="<?php echo VS_PRIVATE ?>" <?php check_checked( $t_defaults['view_state'], VS_PRIVATE ) ?> />
				<span class="lbl padding-6"><?php echo lang_get( 'private' ) ?></span>
			</label>
		</td>
	</tr>
<?php
	}

	# Relationship (in case of cloned bug creation...)
	if( $f_master_bug_id > 0 ) {
?>
	<tr>
		<th class="category">
			<?php echo lang_get( 'relationship_with_parent' ) ?>
		</th>
		<td>
			<select class="input-sm" name="rel_type">
				<?php print_option_list( $t_configs['relationship_types'], $t_defaults['relationship_type'] ) ?>
			</select>
			<?php echo '<strong>' . lang_get( 'bug' ) . ' ' . bug_format_id( $f_master_bug_id ) . '</strong>' ?>
		</td>
	</tr>

	<tr>
		<td class="category">
			<?php echo lang_get( 'copy_from_parent' ) ?>
		</td>
		<td>
			<label>
				<input <?php echo helper_get_tab_index() ?> type="checkbox" class="ace" id="copy_notes_from_parent" name="copy_notes_from_parent" <?php check_checked( $f_copy_notes_from_parent ) ?> />
				<span class="lbl padding-6"><?php echo lang_get( 'copy_notes_from_parent' ) ?></span>
			</label>
			&#160;&#160;&#160;&#160;
			<label>
				<input <?php echo helper_get_tab_index() ?> type="checkbox" class="ace" id="copy_attachments_from_parent" name="copy_attachments_from_parent" <?php check_checked( $f_copy_attachments_from_parent ) ?> />
				<span class="lbl padding-6"><?php echo lang_get( 'copy_attachments_from_parent' ) ?></span>
			</label>
		</td>
	</tr>
<?php
	}
?>
	<tr>
		<th class="category">
			<?php print_documentation_link( 'report_stay' ) ?>
		</th>
		<td>
			<label>
				<input <?php echo helper_get_tab_index() ?> type="checkbox" class="ace" id="report_stay" name="report_stay" <?php check_checked( $f_report_stay ) ?> />
				<span class="lbl padding-6"><?php echo lang_get( 'check_report_more_bugs' ) ?></span>
			</label>
		</td>
	</tr>
</table>
</div>
</div>
<div class="widget-toolbox padding-8 clearfix">
	<span class="required pull-right"> * <?php echo lang_get( 'required' ) ?></span>
	<input <?php echo helper_get_tab_index() ?> type="submit" class="btn btn-primary btn-white btn-round" value="<?php echo lang_get( 'submit_report_button' ) ?>" />
</div>
</div>
</div>
</form>
</div>
<?php
layout_page_end();
