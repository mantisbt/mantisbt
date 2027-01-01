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
 * Error API
 *
 * @package CoreAPI
 * @subpackage ErrorAPI
 * @copyright Copyright 2000 - 2002  Kenzaburo Ito - kenito@300baud.org
 * @copyright Copyright 2002  MantisBT Team - mantisbt-dev@lists.sourceforge.net
 * @link http://www.mantisbt.org
 *
 * @uses compress_api.php
 * @uses config_api.php
 * @uses constant_api.php
 * @uses database_api.php
 * @uses html_api.php
 * @uses lang_api.php
 */

use Mantis\Exceptions\ErrorHandlerException;
use Mantis\Exceptions\MantisException;

require_api( 'compress_api.php' );
require_api( 'config_api.php' );
require_api( 'constant_inc.php' );
require_api( 'database_api.php' );
require_api( 'html_api.php' );
require_api( 'lang_api.php' );

/**
 * Stack containing parameters for error message.
 *
 * Populated by calling {@see error_parameters()}, prior to raising an error
 * with trigger_error. Used in {@see error_string()} to insert parameters in
 * error message's placeholders.
 *
 * Exceptions derived from {@see MantisException} class do not use this, as
 * the parameters are provided as part of the constructor.
 *
 * @global array $g_error_parameters
 */
$g_error_parameters = array();

/**
 * Determine if inline warnings should be printed immediately (true)
 * or at page bottom (false).
 *
 * True initially, layout API sets it to false when the page header has been
 * printed. Call {@see error_delay_reporting()} to change this value.
 *
 * @see error_log_delayed(), error_print_delayed()
 * @global bool $g_error_delay_reporting
 */
$g_error_delay_reporting = true;

/**
 * List of delayed error messages to be printed at page bottom.
 * @global array $g_errors_delayed
 */
$g_errors_delayed = array();

$g_error_handled = false;
$g_error_proceed_url = null;
$g_error_send_page_header = true;

# Make sure we always capture User-defined errors regardless of ini settings
# These can be disabled in config_inc.php, see $g_display_errors
error_reporting( error_reporting() | E_USER_ERROR | E_USER_WARNING | E_USER_NOTICE | E_USER_DEPRECATED );

global $g_bypass_error_handler;
if( !$g_bypass_error_handler ) {
	set_error_handler( 'error_handler' );
	set_exception_handler( 'error_exception_handler' );
}

/**
 * @global Exception $g_exception
 */
$g_exception = null;

/**
 * Unhandled exception handler.
 *
 * @param MantisException|Throwable $p_exception The exception to handle.
 *
 * @return void
 */
function error_exception_handler( Throwable $p_exception ) {
	# @TODO The $g_exception global should no longer be needed. It remains here
	#       during the transition from trigger_error with E_USER_ERROR.
	global $g_exception;
	$g_exception = $p_exception;

	$t_error = $p_exception->getCode();

	if( $p_exception instanceof MantisException ) {
		$t_params = $p_exception->getParams();
		if( !empty( $t_params ) ) {
			call_user_func_array( 'error_parameters', $t_params );
		}

		error_output( $p_exception );
		exit( $t_error );
	}

	# trigger a generic error
	$t_error_description = $p_exception->getMessage();
	error_log( $t_error_description . "\n" . error_stack_trace_as_string() );

	# If show detailed errors is OFF hide PHP exceptions since they sometimes
	# include file path.
	if( OFF == config_get_global( 'show_detailed_errors' ) ) {
		$t_error_description = '';
	}

	error_output( $p_exception );
	exit( ERROR_PHP );
}

/**
 * Get stack trace for the given exception or the last PHP error.
 *
 * @param Throwable|null $p_exception The exception to print the stack trace for.
 *                                    Null will get a PHP error's backtrace.
 * @return array The stack trace as an array
 */
function error_stack_trace( ?Throwable $p_exception = null ) {
	if( $p_exception === null ) {
		global $g_exception;
		$p_exception = $g_exception;
	}

	if ( $p_exception === null ) {
		# The reported stack trace should begin with the function call where the
		# error was triggered, so we remove the internal error handler calls
		# (this function, its parent and the error handler itself).
		$t_stack = array_slice( debug_backtrace(), 3 );
	} else {
		$t_stack = $p_exception->getTrace();
		if( $p_exception instanceof ErrorHandlerException ) {
			# Remove the error handler from the stack trace
			array_shift( $t_stack );
		}
	}

	return $t_stack;
}

/**
 * Default error handler.
 *
 * This handler will not receive E_ERROR, E_PARSE, E_CORE_*, or E_COMPILE_* errors.
 *
 * @param int        $p_type  Contains the level of the error raised, as an integer.
 * @param int|string $p_error For Mantis internal errors (i.e. of type E_USER_*),
 *                            contains the error number (see ERROR_* constants);
 *                            otherwise (system errors), the error message as a string.
 * @param string     $p_file  Contains the filename that the error was raised in, as a string.
 * @param int        $p_line  Contains the line number the error was raised at, as an integer.
 *
 * @return void
 *
 * @internal
 * @uses lang_api.php
 * @uses config_api.php
 * @uses compress_api.php
 * @uses database_api.php (optional)
 * @uses html_api.php (optional)
 */
function error_handler( $p_type, $p_error, $p_file, $p_line ) {
	# check if errors were disabled with @ somewhere in this call chain
	if( !( error_reporting() & $p_type ) ) {
		return;
	}

	$t_db_connected = function_exists( 'db_is_connected' ) && db_is_connected();

	# flush any language overrides to return to user's natural default
	$t_lang_pushed = false;
	if( $t_db_connected ) {
		lang_push( lang_get_default() );
		$t_lang_pushed = true;
	}

	# Special handling for missing language strings, as we do not want to
	# display information about lang_get() call; instead, we need details
	# about the actual location of the missing string.
	if( $p_error == ERROR_LANG_STRING_NOT_FOUND ) {
		# Loop through the call stack, until we find the first call to
		# lang_get() outside of lang API.
		foreach( error_stack_trace() as $t_error ) {
			/**
			 * @var string $v_file
			 * @var string $v_line
			 * @var string $v_function
			 */
			extract( $t_error, EXTR_PREFIX_ALL, 'v' );
			if( basename( $v_file ) != 'lang_api.php' && $v_function == 'lang_get' ) {
				$p_file = $v_file;
				$p_line = $v_line;
				break;
			}
		}
	}

	# Convert the error to an Exception to handle the output details
	# and adapt it based on error type.
	switch( $p_type ) {
		/** @noinspection PhpMissingBreakStatementInspection */
		case E_USER_DEPRECATED:
			# Get details about the error, to facilitate debugging with a more
			# useful message including filename and line number.
			error_delay_reporting();
			# Fall through
		case E_USER_ERROR:
			# Calling trigger_error() for E_USER_ERROR is deprecated in PHP 8.4.
			# This case only remains for backwards-compatibility, to catch any
			# legacy trigger_error() call that has not been converted to throw
			# Exceptions to be handled by error_exception_handler().
		case E_USER_WARNING:
			$t_exception = new ErrorHandlerException( '', $p_error, $p_type, $p_file, $p_line );
			break;
		case E_WARNING:
		case E_NOTICE:
		case E_RECOVERABLE_ERROR:
		case E_DEPRECATED:
		case E_USER_NOTICE:
		default:
			# No special handling for these error levels
			# The default case should never happen - keep it around just in case
			$t_exception = new ErrorHandlerException( $p_error, 0, $p_type, $p_file, $p_line );
			break;
	}

	error_output( $t_exception );

	if( $t_lang_pushed ) {
		lang_pop();
	}
}

/**
 * Fatal error handler.
 *
 * Callback for register_shutdown_function() {@see shutdown_functions_register()}.
 *
 * Handle fatal PHP errors not caught by {@see error_handler()}: display an
 * informative message and stop processing of further shudown functions.
 *
 * @return void
 */
function error_fatal_handler(): void {
	$t_error = error_get_last();
	if( $t_error === null ) {
		return;
	}

	/**
	 * @var int    $v_error_type
	 * @var string $v_error_message
	 * @var string $v_error_file
	 * @var int    $v_error_line
	 * @var array  $v_error_trace
	 */
	extract( $t_error, EXTR_PREFIX_ALL, 'v_error' );

	# Check if it's a fatal error; if not, stop here (normal shutdown)
	$t_fatal_errors = [
		E_ERROR, E_PARSE, E_CORE_ERROR, E_CORE_WARNING,
		E_COMPILE_ERROR, E_COMPILE_WARNING, E_RECOVERABLE_ERROR
	];
	if( !in_array( $v_error_type, $t_fatal_errors ) ) {
		return;
	}

	# Build a map of PHP error constant strings for display
	$t_php_error_constants = array_flip(
		array_filter( get_defined_constants(true)['Core'],
			function($key) {
				return str_starts_with($key, 'E_');
			},
			ARRAY_FILTER_USE_KEY
		)
	);

	if( config_get_global( 'show_detailed_errors' ) ) {
		# Backtrace is available since PHP 8.5 (if fatal_error_backtraces is enabled in php.ini)
		if( isset( $v_error_trace ) ) {
			# TODO: check if error_print_stack_trace() can be used here
		}
	} else {
		# Only keep relative path to the offending file
		$t_absolute_path = config_get_global( 'absolute_path' );
		$v_error_file = './' . str_replace( $t_absolute_path, '', $v_error_file );
	}
	$v_error_trace ??= '';

	echo <<<HTML
		<h2>FATAL ERROR: $t_php_error_constants[$v_error_type]</h2>
		<p>$v_error_message</p>
		<p>in $v_error_file line $v_error_line</p>
		<pre>$v_error_trace</pre>
		HTML;

	# Stop processing of further shutdown functions
	exit(255);
}

/**
 * Prints the error.
 *
 * Depending on context and error type, this can be an HTML error page with or
 * without details, a banner, or plain-text output (for CLI).
 *
 * @param MantisException|ErrorHandlerException|Throwable $p_error The Error to display.
 *
 * @return void
 * @noinspection PhpDocMissingThrowsInspection ClientException could technically
 *               be thrown by auth_is_user_authenticated() but this should not
 *               happen in this context.
 */
function error_output( Throwable $p_error ) {
	global $g_error_send_page_header, $g_error_handled, $g_error_proceed_url;

	$t_show_detailed_errors = config_get_global( 'show_detailed_errors' ) == ON;
	$t_db_connected = function_exists( 'db_is_connected' ) && db_is_connected();
	$t_html_api = function_exists( 'html_end' );

	# Determine display method, forcing errors to HALT.
	$t_display_error_methods = config_get_global( 'display_errors' );
	$t_type = method_exists( $p_error, 'getSeverity' ) ? $p_error->getSeverity() : E_ERROR;
	$t_method = $t_display_error_methods[$t_type] ?? $t_display_error_methods[E_ALL] ?? DISPLAY_ERROR_NONE;
	# @TODO E_USER_ERROR should be removed once the migration to Exceptions is complete
	if( $t_type == E_USER_ERROR || $t_type == E_ERROR || $t_type == E_RECOVERABLE_ERROR ) {
		$t_method = DISPLAY_ERROR_HALT;
	}

	$t_error_type = method_exists( $p_error, 'getErrorType' )
		? $p_error->getErrorType()
		: 'INTERNAL APPLICATION ERROR';
	$t_localized_message = method_exists( $p_error, 'getLocalizedMessage' )
		? $p_error->getLocalizedMessage()
		: $p_error->getMessage();

	if( php_sapi_name() == 'cli' ) {
		if( DISPLAY_ERROR_NONE != $t_method ) {
			echo $p_error->getErrorType() . ": $t_localized_message\n";

			if( $t_show_detailed_errors ) {
				echo "\n";
				error_print_stack_trace( $p_error );
			}
		}
		if( DISPLAY_ERROR_HALT == $t_method ) {
			exit(1);
		}
	} else {
		$t_error_description = nl2br( $t_localized_message );

		# Append error location (file & line number) to the message when the
		# error is displayed inline or when not showing detailed errors.
		if( ( !$t_show_detailed_errors || $t_method == DISPLAY_ERROR_INLINE )
			&& $p_error instanceof ErrorException
		) {
			$t_error_description .= " in '" . $p_error->getFile() ."' line " . $p_error->getLine();
		}

		switch( $t_method ) {
			case DISPLAY_ERROR_HALT:
				# disable any further event callbacks
				if( function_exists( 'event_clear_callbacks' ) ) {
					event_clear_callbacks();
				}

				$t_oblen = ob_get_length();
				if( $t_oblen > 0 ) {
					$t_old_contents = ob_get_contents();
					if( !error_handled() ) {
						# Retrieve the previously output header
						if( false !== preg_match_all( '|^(.*)(</head>.*$)|is', $t_old_contents, $t_result )
							&& isset( $t_result[1] )
							&& isset( $t_result[1][0] )
						) {
							$t_old_headers = $t_result[1][0];
							unset( $t_old_contents );
						}
					}
				}

				# We need to ensure compression is off - otherwise the compression headers are output.
				compress_disable();

				# then clean the buffer, leaving output buffering on.
				if( $t_oblen > 0 ) {
					ob_clean();
				}

				# If HTML error output was disabled, set the HTTP response code and stop
				if( defined( 'DISABLE_INLINE_ERROR_REPORTING' ) ) {
					if( DISABLE_INLINE_ERROR_REPORTING == 'text' ) {
						# Send error message as response body
						header( 'Content-Type: text/plain' );
						echo $t_error_description;
					}
					http_response_code( error_map_mantis_error_to_http_code( $p_error->getCode() ) );
					exit( $p_error->getCode() );
				}

				# don't send the page header information if it has already been sent
				if( $g_error_send_page_header ) {
					if( $t_html_api ) {
						layout_page_header();
						if( $p_error->getCode() != ERROR_DB_QUERY_FAILED && $t_db_connected ) {
							/** @noinspection PhpUnhandledExceptionInspection */
							if( auth_is_user_authenticated() ) {
								layout_page_begin();
							} else {
								# The simpler layout to avoid the possible endless redirect loop
								layout_admin_page_begin();
							}
						}
					} else {
						layout_page_header( $t_error_type );
					}
				} else {
					# Output the previously sent headers, if defined
					if( isset( $t_old_headers ) ) {
						echo $t_old_headers, "\n";
						layout_page_header_end();
						layout_page_begin();
					}
				}

				echo '<div class="col-md-12 col-xs-12">';
				echo '<div class="space-20"></div>', "\n";
				echo '<div class="alert alert-danger">', "\n";

				echo '<p class="bold">' . $t_error_type . '</p>', "\n";
				echo '<p>', $t_error_description, '</p>', "\n";

				echo '<p class="error-info">';
				if( null === $g_error_proceed_url ) {
					echo lang_get( 'error_no_proceed' );
				} else {
					echo '<a href="', $g_error_proceed_url, '">', lang_get( 'proceed' ), '</a>';
				}
				echo '</p>', "\n";

				if( $t_show_detailed_errors ) {
					error_print_details( $p_error->getFile(), $p_error->getLine() );
					error_print_stack_trace( $p_error );
				}
				echo '</div></div>';

				if( isset( $t_old_contents ) ) {
					echo '<div class="col-md-12 col-xs-12">';
					echo '<div class="space-20"></div>';
					echo '<div class="alert alert-warning">';
					echo '<div class="warning">Previous non-fatal errors occurred.  Page contents follow.</div>';
					echo '<p>';
					echo $t_old_contents;
					echo '</p></div></div>';
				}

				if( $t_html_api ) {
					if( $p_error->getCode() != ERROR_DB_QUERY_FAILED && $t_db_connected ) {
						/** @noinspection PhpUnhandledExceptionInspection */
						if( auth_is_user_authenticated() ) {
							layout_page_end();
						} else {
							layout_admin_page_end();
						}
					} else {
						layout_body_javascript();
						html_body_end();
						html_end();
					}
				} else {
					echo '</body></html>', "\n";
				}

				# Return proper HTTP status code for error
				http_response_code( error_map_mantis_error_to_http_code( $p_error->getCode() ) );
				exit(1);

			case DISPLAY_ERROR_INLINE:
				if( !defined( 'DISABLE_INLINE_ERROR_REPORTING' ) ) {
					global $g_error_delay_reporting;
					if( $g_error_delay_reporting ) {
						error_log_delayed( $t_error_type . ': ' . $t_error_description );
					} else {
						echo '<div class="alert alert-warning">', $t_error_type, ': ', $t_error_description, '</div>';
					}
				}
				$g_error_handled = true;
				break;

			default:
				# do nothing - note we treat this as we've not handled an error, so any redirects go through.
		}
	}

	$g_error_proceed_url = null;
}


/**
 * Error handler to convert PHP errors to Exceptions.
 *
 * This is used to temporarily override the default error handler, when it is
 * required to catch a PHP error (e.g. when unserializing data in install
 * helper functions).
 *
 * @param int    $p_type    Level of the error raised.
 * @param string $p_error   Error message.
 * @param string $p_file    Filename that the error was raised in.
 * @param int    $p_line    Line number the error was raised at.
 *
 * @throws ErrorException
 */
function error_convert_to_exception( $p_type, $p_error, $p_file, $p_line ) {
	throw new ErrorException( $p_error, 0, $p_type, $p_file, $p_line );
}

/**
 * Instruct the error handler to delay display of inline warnings.
 *
 * This should be called prior to trigger_error() when required, e.g. when
 * a warning could be triggered before the page layout has been sent.
 *
 * @param bool $p_delay If true (default), inline warnings will be logged and
 *                      display at the end of the page instead of being printed
 *                      immediately.
 *
 * @return void
 */
function error_delay_reporting( bool $p_delay = true) {
	global $g_error_delay_reporting;
	$g_error_delay_reporting = $p_delay;
}

/**
 * Enqueues an error message for later display.
 *
 * @see error_print_delayed()
 *
 * @param string $p_message Error message
 *
 * @return void
 */
function error_log_delayed( $p_message ) {
	global $g_errors_delayed;
	$g_errors_delayed[] = $p_message;
}

/**
 * Prints messages from the delayed errors queue.
 *
 * The error handler enqueues deprecation warnings that would be printed inline,
 * to avoid display issues when they are triggered within html tags. Only unique
 * messages are printed.
 *
 * @return void
 */
function error_print_delayed() {
	global $g_errors_delayed;

	if( !empty( $g_errors_delayed ) ) {
		echo '<div class="space-10 clearfix"></div>', "\n";
		echo '<div id="delayed-errors" class="alert alert-warning">';
		foreach( array_unique( $g_errors_delayed ) as $t_error ) {
			echo "\n" . '<div class="error-inline">', $t_error, '</div>';
		}
		echo "\n" . '</div>';

		$g_errors_delayed = array();
	}

	# Make sure any subsequent inline errors are displayed
	error_delay_reporting( false );
}

/**
 * Print out the error details.
 *
 * @param string $p_file File error occurred in.
 * @param int    $p_line Line number error occurred on.
 *
 * @return void
 */
function error_print_details( $p_file, $p_line ) {
?>
	<div class="error-details">
		<hr>
		<h2>Detailed error information</h2>
		<ul>
			<li>Full path:
				<span class="code">
					<?php echo htmlentities( $p_file, ENT_COMPAT, 'UTF-8' );?>
				</span>
			</li>
			<li>Line number:
				<span class="code"><?php echo $p_line ?></span>
			</li>
		</ul>
	</div>
<?php
}


/**
 * Get the stack trace as a string that can be logged or echoed to CLI output.
 *
 * @param Exception|null $p_exception The exception to print stack trace for.
 *                                    Null will check last seen exception.
 *
 * @return string multi-line printout of stack trace.
 */
function error_stack_trace_as_string( $p_exception = null ) {
	$t_stack = error_stack_trace( $p_exception );
	$t_output = '';

	foreach( $t_stack as $t_frame ) {
		$t_output .= ( $t_frame['file'] ?? '-' ) . ': ' .
			( $t_frame['line'] ?? '-' ) . ': ' .
			( $t_frame['class'] ?? '-' ) . ' - ' .
			( $t_frame['type'] ?? '-' ) . ' - ' .
			( $t_frame['function'] ?? '-' );

		$t_args = array();
		if( !empty( $t_frame['args'] ) ) {
			foreach( $t_frame['args'] as $t_value ) {
				$t_args[] = error_build_parameter_string( $t_value );
			}

			$t_output .= '( ' . implode( ', ', $t_args ) . " )\n";
		} else {
			$t_output .= "()\n";
		}
	}

	return $t_output;
}

/**
 * Print out a stack trace.
 *
 * @param Exception|null $p_exception The exception to print stack trace for.
 *                                    Null will check last seen exception.
 */
function error_print_stack_trace( $p_exception = null ) {
	if( php_sapi_name() == 'cli' ) {
		echo error_stack_trace_as_string( $p_exception );
		return;
	}

	$t_stack = error_stack_trace( $p_exception );
	if( empty( $t_stack ) ) {
		return;
	}
?>
	<h3>Stack trace</h3>
		<div class="table-responsive">
			<table class="table table-bordered table-striped table-condensed">
				<tr>
					<th>#</th>
					<th>Filename</th>
					<th>Line</th>
					<th>Class</th>
					<th>Type</th>
					<th>Function</th>
					<th>Args</th>
				</tr>
<?php
	foreach( $t_stack as $t_id => $t_frame ) {
		if( !empty( $t_frame['args'] ) ) {
			$t_args = array();
			foreach( $t_frame['args'] as $t_value ) {
				$t_args[] = error_build_parameter_string( $t_value );
			}
		} else {
			$t_args = array('-');
		}

		printf(
			"<tr>\n" . str_repeat( "<td>%s</td>\n", 7 ) . "</tr>\n",
			$t_id,
			isset( $t_frame['file'] ) ? htmlentities( $t_frame['file'], ENT_COMPAT, 'UTF-8' ) : '-',
			$t_frame['line'] ?? '-',
			$t_frame['class'] ?? '-',
			$t_frame['type'] ?? '-',
			$t_frame['function'] ?? '-',
			htmlentities( implode( ', ', $t_args ), ENT_COMPAT, 'UTF-8' )
		);

	}
	echo '</table>', '</div>';
}

/**
 * Build a string describing the parameters to a function.
 *
 * @param string|array|object $p_param    Parameter.
 * @param bool                $p_showtype Default true.
 * @param int                 $p_depth    Default 0.
 *
 * @return string
 */
function error_build_parameter_string( $p_param, $p_showtype = true, $p_depth = 0 ) {
	if( $p_depth++ > 10 ) {
		return '<strong>***Nesting Level Too Deep***</strong>';
	}

	if( is_array( $p_param ) ) {
		$t_results = array();

		foreach( $p_param as $t_key => $t_value ) {
			$t_results[] = '[' . error_build_parameter_string( $t_key, false, $p_depth ) . '] => ' . error_build_parameter_string( $t_value, false, $p_depth );
		}

		return '<array> { ' . implode( ', ', $t_results ) . ' }';
	} else if( is_object( $p_param ) ) {
		$t_results = array();

		$t_class_name = get_class( $p_param );
		$t_inst_vars = get_object_vars( $p_param );

		foreach( $t_inst_vars as $t_name => $t_value ) {
			$t_results[] = '[' . $t_name . '] => ' . error_build_parameter_string( $t_value, false, $p_depth );
		}

		return '<Object><' . $t_class_name . '> ( ' . implode( ', ', $t_results ) . ' )';
	} else {
		if( $p_showtype ) {
			return '<' . gettype( $p_param ) . '>' . var_export( $p_param, true );
		} else {
			return var_export( $p_param, true );
		}
	}
}

/**
 * Return an error string (in the current language) for the given error.
 *
 * @param int        $p_error  Id of error string to localize.
 * @param array|null $p_params Error parameters. If null, will retrieve
 *                             parameters from {@see $g_error_parameters}
 * @return string
 * @access public
 */
function error_string( $p_error, ?array $p_params = null ) {
	# Retrieve localized error message
	$t_lang = null;
	while( true ) {
		$t_all_error_messages = lang_get( 'MANTIS_ERROR', $t_lang );
		if( array_key_exists( $p_error, $t_all_error_messages ) ) {
			$t_error_message = $t_all_error_messages[$p_error];
			break;
		} elseif( is_null( $t_lang ) ) {
			# Error string not found, fall back to English and try again
			$t_lang = 'english';
		} else {
			# Error string not found
			$t_error_message = lang_get( 'missing_error_string' );
			# Prepend the error number
			$p_params = [$p_error];
			break;
		}
	}

	# Special handling for generic error type
	# Append detailed error information if a parameter has been provided.
	switch( $p_error ) {
		case ERROR_GENERIC:
			$t_error_message .= PHP_EOL . error_string( ERROR_GENERIC_DETAILS, $p_params );
			break;
		case ERROR_PLUGIN_RUNTIME:
			# Extract run-time error parameters and generate the message
			$t_basename = array_shift( $p_params );
			$t_error_code = array_shift( $p_params );

			$t_error_message .= PHP_EOL . error_string( $t_error_code, $p_params );

			# Prepare parameters for the run-time error itself
			$p_params = [$t_basename];
			break;
	}

	# Get number of placeholders in error message
	$t_count = preg_match_all( '/%(?:\d+\$)?[bcdeEfFgGhHosuxX]/', $t_error_message );
	if( $t_count > 0 ) {
		# No arameters were provided, pop them off the global stack
		if( $p_params === null ) {
			global $g_error_parameters;
			$p_params = array_slice( $g_error_parameters, 0, $t_count );
			array_splice( $g_error_parameters, 0, $t_count );
		}

		# Pad the parameter array to ensure we don't get errors from vsprintf
		# in case the caller didn't provide enough for the error string.
		$p_params = array_pad( $p_params, $t_count, '' );
	} else {
		$p_params = [];
	}

	# Prepare error parameters for display
	foreach( $p_params as &$t_value ) {
		# Logic copied from string_html_specialchars(), to enable output of
		# error messages even if core is not fully initialized.
		# Modified to allow <br> tags
		$t_value = preg_replace(
			[ '/&amp;(#[0-9]+|[a-z]+);/i', '|&lt;(br)\s*/?&gt;|i' ],
			[ '&$1;', '<&$1>' ],
			@htmlspecialchars( $t_value, ENT_COMPAT, 'UTF-8' )
		);
	}

	# Special handling for generic error type
	# Do not display details if none provided
	if( $p_error == ERROR_GENERIC_DETAILS && !$p_params[0] ) {
		return '';
	}

	return vsprintf( $t_error_message, $p_params );
}

/**
 * Check if we have handled an error during this page.
 *
 * @return bool True if an error has been handled, false otherwise
 */
function error_handled() {
	global $g_error_handled;

	return( true == $g_error_handled );
}

/**
 * Set parameters to be used when displaying the next error.
 *
 * Some error messages accept placeholders to provide additional information
 * about the error.
 *
 * When writing internationalized error messages, parameters can be inserted in
 * any order, through the use of numbered placeholders (e.g. `%1$s`) in the
 * string; see
 * {@link https://www.php.net/manual/en/function.sprintf.php PHP manual for sprintf()}.
 *
 * This function takes a variable number of parameters. You should be careful
 * to provide the exact number of parameters expected by the error being thrown.
 *
 * @see $g_error_parameters
 *
 * @return void
 *
 * @access public
 */
function error_parameters() {
	global $g_error_parameters;

	$g_error_parameters = array_merge( func_get_args(), $g_error_parameters );
}

/**
 * Set a URL to give to the user to proceed after viewing the error.
 *
 * @param string $p_url URL given to user after viewing the error.
 *
 * @return void
 *
 * @access public
 */
function error_proceed_url( $p_url ) {
	global $g_error_proceed_url;

	$g_error_proceed_url = $p_url;
}


/**
 * Maps MantisBT errors to the appropriate HTTP status code.
 *
 * @param int $p_error MantisBT error code (ERROR_xxx constant).
 *
 * @return int HTTP status code.
 */
function error_map_mantis_error_to_http_code( $p_error ) {
	switch( $p_error ) {
		case ERROR_NO_FILE_SPECIFIED:
		case ERROR_FILE_DISALLOWED:
		case ERROR_DUPLICATE_PROJECT:
		case ERROR_EMPTY_FIELD:
		case ERROR_INVALID_REQUEST_METHOD:
		case ERROR_INVALID_SORT_FIELD:
		case ERROR_INVALID_DATE_FORMAT:
		case ERROR_INVALID_RESOLUTION:
		case ERROR_FIELD_TOO_LONG:
		case ERROR_CONFIG_OPT_NOT_FOUND:
		case ERROR_CONFIG_OPT_CANT_BE_SET_IN_DB:
		case ERROR_CONFIG_OPT_BAD_SYNTAX:
		case ERROR_GPC_VAR_NOT_FOUND:
		case ERROR_GPC_ARRAY_EXPECTED:
		case ERROR_GPC_ARRAY_UNEXPECTED:
		case ERROR_GPC_NOT_NUMBER:
		case ERROR_FILE_TOO_BIG:
		case ERROR_FILE_NOT_ALLOWED:
		case ERROR_FILE_DUPLICATE:
		case ERROR_FILE_NO_UPLOAD_FAILURE:
		case ERROR_PROJECT_NAME_NOT_UNIQUE:
		case ERROR_PROJECT_NAME_INVALID:
		case ERROR_PROJECT_RECURSIVE_HIERARCHY:
		case ERROR_USER_NAME_NOT_UNIQUE:
		case ERROR_USER_CREATE_PASSWORD_MISMATCH:
		case ERROR_USER_NAME_INVALID:
		case ERROR_USER_DOES_NOT_HAVE_REQ_ACCESS:
		case ERROR_USER_CHANGE_LAST_ADMIN:
		case ERROR_USER_REAL_NAME_INVALID:
		case ERROR_USER_EMAIL_NOT_UNIQUE:
		case ERROR_BUG_DUPLICATE_SELF:
		case ERROR_BUG_RESOLVE_DEPENDANTS_BLOCKING:
		case ERROR_BUG_CONFLICTING_EDIT:
		case ERROR_EMAIL_INVALID:
		case ERROR_EMAIL_DISPOSABLE:
		case ERROR_CUSTOM_FIELD_NAME_NOT_UNIQUE:
		case ERROR_CUSTOM_FIELD_IN_USE:
		case ERROR_CUSTOM_FIELD_INVALID_VALUE:
		case ERROR_CUSTOM_FIELD_INVALID_DEFINITION:
		case ERROR_CUSTOM_FIELD_NOT_LINKED_TO_PROJECT:
		case ERROR_CUSTOM_FIELD_INVALID_PROPERTY:
		case ERROR_CATEGORY_DUPLICATE:
		case ERROR_NO_COPY_ACTION:
		case ERROR_CATEGORY_NOT_FOUND_FOR_PROJECT:
		case ERROR_VERSION_DUPLICATE:
		case ERROR_SPONSORSHIP_NOT_ENABLED:
		case ERROR_SPONSORSHIP_AMOUNT_TOO_LOW:
		case ERROR_SPONSORSHIP_SPONSOR_NO_EMAIL:
		case ERROR_RELATIONSHIP_SAME_BUG:
		case ERROR_LOST_PASSWORD_CONFIRM_HASH_INVALID:
		case ERROR_LOST_PASSWORD_NO_EMAIL_SPECIFIED:
		case ERROR_LOST_PASSWORD_NOT_MATCHING_DATA:
		case ERROR_SIGNUP_NOT_MATCHING_CAPTCHA:
		case ERROR_TAG_DUPLICATE:
		case ERROR_TAG_NAME_INVALID:
		case ERROR_TAG_NOT_ATTACHED:
		case ERROR_TAG_ALREADY_ATTACHED:
		case ERROR_COLUMNS_DUPLICATE:
		case ERROR_COLUMNS_INVALID:
		case ERROR_API_TOKEN_NAME_NOT_UNIQUE:
		case ERROR_INVALID_FIELD_VALUE:
		case ERROR_PROJECT_SUBPROJECT_DUPLICATE:
		case ERROR_PROJECT_SUBPROJECT_NOT_FOUND:
		case ERROR_FILTER_RELATIVE_DATE_MODE_MIXED:
			return HTTP_STATUS_BAD_REQUEST;

		case ERROR_BUG_NOT_FOUND:
		case ERROR_FILE_NOT_FOUND:
		case ERROR_BUGNOTE_NOT_FOUND:
		case ERROR_PROJECT_NOT_FOUND:
		case ERROR_USER_PREFS_NOT_FOUND:
		case ERROR_USER_PROFILE_NOT_FOUND:
		case ERROR_USER_BY_NAME_NOT_FOUND:
		case ERROR_USER_BY_ID_NOT_FOUND:
		case ERROR_USER_BY_EMAIL_NOT_FOUND:
		case ERROR_USER_BY_REALNAME_NOT_FOUND:
		case ERROR_NEWS_NOT_FOUND:
		case ERROR_BUG_REVISION_NOT_FOUND:
		case ERROR_CUSTOM_FIELD_NOT_FOUND:
		case ERROR_CATEGORY_NOT_FOUND:
		case ERROR_VERSION_NOT_FOUND:
		case ERROR_SPONSORSHIP_NOT_FOUND:
		case ERROR_RELATIONSHIP_NOT_FOUND:
		case ERROR_FILTER_NOT_FOUND:
		case ERROR_TAG_NOT_FOUND:
		case ERROR_TOKEN_NOT_FOUND:
		case ERROR_USER_TOKEN_NOT_FOUND:
		case ERROR_PLUGIN_ENTITY_NOT_FOUND:
			return HTTP_STATUS_NOT_FOUND;

		case ERROR_ACCESS_DENIED:
		case ERROR_PROTECTED_ACCOUNT:
		case ERROR_HANDLER_ACCESS_TOO_LOW:
		case ERROR_USER_CURRENT_PASSWORD_MISMATCH:
		case ERROR_AUTH_INVALID_COOKIE:
		case ERROR_BUG_READ_ONLY_ACTION_DENIED:
		case ERROR_LDAP_AUTH_FAILED:
		case ERROR_LDAP_USER_NOT_FOUND:
		case ERROR_SPONSORSHIP_HANDLER_ACCESS_LEVEL_TOO_LOW:
		case ERROR_SPONSORSHIP_ASSIGNER_ACCESS_LEVEL_TOO_LOW:
		case ERROR_RELATIONSHIP_ACCESS_LEVEL_TO_DEST_BUG_TOO_LOW:
		case ERROR_LOST_PASSWORD_NOT_ENABLED:
		case ERROR_LOST_PASSWORD_MAX_IN_PROGRESS_ATTEMPTS_REACHED:
		case ERROR_FORM_TOKEN_INVALID:
			return HTTP_STATUS_FORBIDDEN;

		case ERROR_SPAM_SUSPECTED:
			return HTTP_STATUS_TOO_MANY_REQUESTS;

		case ERROR_CONFIG_OPT_INVALID:
		case ERROR_FILE_INVALID_UPLOAD_PATH:
			# TODO: These are configuration or db state errors.
			return HTTP_STATUS_INTERNAL_SERVER_ERROR;

		default:
			return HTTP_STATUS_INTERNAL_SERVER_ERROR;
	}
}
