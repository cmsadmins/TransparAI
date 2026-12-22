<?php
/**
 * Media library UI: checkbox and detection info in the attachment details,
 * badges, filters (grid + list, incl. the review queue), bulk actions and
 * notices.
 *
 * @package   TransparAI
 * @author    Patrick Schlesinger
 * @copyright 2026 Patrick Schlesinger
 * @license   GPL-2.0-or-later https://www.gnu.org/licenses/gpl-2.0.html
 */

declare( strict_types = 1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media library integration.
 */
final class TransparAI_Media_Library {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_filter( 'attachment_fields_to_edit', array( self::class, 'attachment_fields' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( self::class, 'attachment_save' ), 10, 2 );

		add_filter( 'wp_prepare_attachment_for_js', array( self::class, 'prepare_js' ), 10, 2 );
		add_filter( 'ajax_query_attachments_args', array( self::class, 'ajax_filter' ) );
		add_action( 'wp_ajax_transparai_bulk', array( self::class, 'ajax_bulk' ) );
		add_action( 'wp_ajax_transparai_inspect', array( self::class, 'ajax_inspect' ) );
		add_action( 'wp_ajax_transparai_media_action', array( self::class, 'ajax_media_action' ) );
		add_action( 'wp_enqueue_media', array( self::class, 'enqueue_media_assets' ) );

		add_filter( 'manage_media_columns', array( self::class, 'media_column' ) );
		add_filter( 'manage_upload_sortable_columns', array( self::class, 'sortable_column' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'media_column_content' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'list_filter_dropdown' ) );
		add_action( 'pre_get_posts', array( self::class, 'list_filter_query' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_list_assets' ) );

		add_filter( 'bulk_actions-upload', array( self::class, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( self::class, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'bulk_notice' ) );
		add_action( 'admin_notices', array( self::class, 'review_hint' ) );
		add_action( 'admin_post_transparai_review_hint', array( self::class, 'dismiss_review_hint' ) );
	}

	public const USER_REVIEW_HINT = 'transparai_review_hint_dismissed';

	/**
	 * Above the review queue: the three questions that decide whether a
	 * detected image needs a label at all. Shown until the user hides it.
	 */
	public static function review_hint(): void {
		$filter = isset( $_GET['transparai_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['transparai_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only hint on the list filter.
		if ( 'detected' !== $filter ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->id || '1' === (string) get_user_meta( get_current_user_id(), self::USER_REVIEW_HINT, true ) ) {
			return;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=transparai_review_hint' ), 'transparai_review_hint' );
		echo '<div class="notice notice-info trai-review-hint"><p><strong>' . esc_html__( 'Does this image need a label?', 'transparai' ) . '</strong> '
			. esc_html__( 'Article 50(4) of the EU AI Act asks deployers to disclose deepfakes: AI images that look like real people, places, objects or events and could pass for genuine, including realistic product shots and stock-style photos. Three questions help: Does it look like a photograph of something real? Was it published on or after 2 August 2026? Is it more than an obvious illustration or cartoon? Labeling never hurts, and the machine-readable marking is written either way; this hint is not legal advice.', 'transparai' )
			. ' <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Hide this note', 'transparai' ) . '</a></p></div>';
	}

	/**
	 * Remember that this user has read the review hint.
	 */
	public static function dismiss_review_hint(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'transparai' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'transparai_review_hint' );
		update_user_meta( get_current_user_id(), self::USER_REVIEW_HINT, '1' );
		$referer = (string) wp_get_referer();
		wp_safe_redirect( '' !== $referer ? $referer : admin_url( 'upload.php?mode=list&transparai_filter=detected' ) );
		exit;
	}

	/**
	 * Media mime types this UI applies to.
	 */
	private static function applies( WP_Post $post ): bool {
		$mime = (string) $post->post_mime_type;
		return str_starts_with( $mime, 'image/' ) || str_starts_with( $mime, 'video/' ) || str_starts_with( $mime, 'audio/' );
	}

	/**
	 * Checkbox + detection details in the attachment fields.
	 *
	 * @param array<string, mixed> $fields Form fields.
	 * @param WP_Post              $post   Attachment.
	 * @return array<string, mixed>
	 */
	public static function attachment_fields( array $fields, WP_Post $post ): array {
		if ( ! self::applies( $post ) ) {
			return $fields;
		}

		$id      = (int) $post->ID;
		$checked = TransparAI_Meta::is_flagged( $id ) ? ' checked="checked"' : '';
		$name    = 'attachments[' . $id . '][transparai_ai]';

		$html = '<label style="display:inline-flex;align-items:center;gap:6px;margin-top:2px;">'
			. '<input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . $checked . ' /> '
			. esc_html__( 'Media is AI-generated', 'transparai' ) . '</label>';

		$detail = self::detection_summary( $id );
		if ( '' !== $detail ) {
			$html .= '<span class="trai-detail">' . $detail . '</span>';
		}

		/* The opposite statement: a camera photo or human work, written into the file too. */
		$human   = TransparAI_Meta::human_type( $id );
		$choices = array(
			''                            => __( 'no declaration', 'transparai' ),
			TransparAI_Meta::DST_CAPTURE  => __( 'camera photo (digitalCapture)', 'transparai' ),
			TransparAI_Meta::DST_CREATION => __( 'human digital work (digitalCreation)', 'transparai' ),
		);
		$html   .= '<span class="trai-human-wrap"><label>' . esc_html__( 'Not AI:', 'transparai' )
			. ' <select name="attachments[' . $id . '][transparai_human]">';
		foreach ( $choices as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $human, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></label></span>';

		if ( '' !== (string) get_post_meta( $id, TransparAI_Meta::KEY_WRITE_ERROR, true ) ) {
			$html .= '<span class="trai-write-error">'
				. esc_html__( 'The file metadata could not be updated (file not writable). The label state in WordPress and the metadata inside the file may differ.', 'transparai' )
				. '</span>';
		}

		if ( TransparAI_Meta::is_detected( $id ) ) {
			$html .= '<span class="trai-review" data-id="' . esc_attr( (string) $id ) . '">'
				. '<button type="button" class="button button-small trai-confirm">' . esc_html__( 'Confirm AI label', 'transparai' ) . '</button> '
				. '<button type="button" class="button button-small trai-dismiss">' . esc_html__( 'Not AI, dismiss', 'transparai' ) . '</button>'
				. '</span>';
		}

		$html .= '<span class="trai-recheck-wrap"><button type="button" class="button-link trai-recheck" data-id="' . esc_attr( (string) $id ) . '">'
			. esc_html__( 'Re-check file metadata', 'transparai' ) . '</button></span>';

		if ( TransparAI_Delivery::enabled() && TransparAI_Meta::is_flagged( $id ) ) {
			$last  = TransparAI_Delivery::last_result( $id );
			$html .= '<span class="trai-delivery-wrap"><button type="button" class="button-link trai-delivery" data-id="' . esc_attr( (string) $id ) . '">'
				. esc_html__( 'Check delivery', 'transparai' ) . '</button>';
			if ( null !== $last ) {
				$html .= '<span class="trai-delivery-result">' . esc_html( TransparAI_Delivery::verdict_label( $last['verdict'] ) ) . '</span>';
			} else {
				$html .= '<span class="trai-delivery-result"></span>';
			}
			$html .= '</span>';
		}

		$html .= '<span class="trai-inspect-wrap"><button type="button" class="button-link trai-inspect" data-id="' . esc_attr( (string) $id ) . '">'
			. esc_html__( 'Show file metadata', 'transparai' ) . '</button><div class="trai-inspect-out" hidden></div></span>';

		$fields['transparai_ai'] = array(
			'label' => __( 'AI content', 'transparai' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => esc_html__( 'Controls the front-end badge, the machine-readable file metadata and the media library filter.', 'transparai' ),
		);

		if ( TransparAI_Meta::is_flagged( $id ) ) {
			$current = TransparAI_Meta::get_badge_position( $id );
			$choices = array(
				''             => __( 'Default (site setting)', 'transparai' ),
				'top-left'     => __( 'Top left', 'transparai' ),
				'top-right'    => __( 'Top right', 'transparai' ),
				'bottom-left'  => __( 'Bottom left', 'transparai' ),
				'bottom-right' => __( 'Bottom right', 'transparai' ),
				'below'        => __( 'Caption line below the image', 'transparai' ),
				'hidden'       => __( 'Hide the visible badge on this image', 'transparai' ),
			);
			/* The id matches the label WordPress prints for this field. */
			$select = '<select id="attachments-' . $id . '-transparai_badge_pos" name="attachments[' . $id . '][transparai_badge_pos]">';
			foreach ( $choices as $value => $label ) {
				$select .= '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$select .= '</select>';

			$fields['transparai_badge_pos'] = array(
				'label' => __( 'Badge position', 'transparai' ),
				'input' => 'html',
				'html'  => $select,
				'helps' => esc_html__( 'Overrides this image only. Use it if a theme overlay covers the badge here.', 'transparai' ),
			);

			$fields['transparai_generator'] = array(
				'label' => __( 'AI generator', 'transparai' ),
				'input' => 'html',
				'html'  => '<input type="text" class="widefat" id="attachments-' . $id . '-transparai_generator" name="attachments[' . $id . '][transparai_generator]" value="'
					. esc_attr( TransparAI_Meta::get_generator( $id ) ) . '" />',
				'helps' => esc_html__( 'Name of the AI tool, e.g. "Midjourney". Shown by the badge source option and the {generator} placeholder.', 'transparai' ),
			);
		}

		return $fields;
	}

	/**
	 * Escaped one-line summary of the stored detection result.
	 */
	private static function detection_summary( int $attachment_id ): string {
		$source = (string) get_post_meta( $attachment_id, TransparAI_Meta::KEY_SOURCE, true );
		if ( '' === $source ) {
			return '';
		}
		$generator  = TransparAI_Meta::get_generator( $attachment_id );
		$confidence = (string) get_post_meta( $attachment_id, TransparAI_Meta::KEY_CONFIDENCE, true );
		$evidence   = (string) get_post_meta( $attachment_id, TransparAI_Meta::KEY_EVIDENCE, true );

		$labels = array(
			'certain' => __( 'certain', 'transparai' ),
			'likely'  => __( 'likely', 'transparai' ),
			'hint'    => __( 'hint', 'transparai' ),
		);

		$parts = array();
		if ( '' !== $generator ) {
			$parts[] = esc_html( $generator );
		}
		$parts[] = esc_html( $source );
		if ( isset( $labels[ $confidence ] ) ) {
			$parts[] = esc_html( $labels[ $confidence ] );
		}

		$summary = implode( ' · ', $parts );
		if ( '' !== $evidence ) {
			$summary .= '<br /><em title="' . esc_attr( $evidence ) . '">' . esc_html( wp_html_excerpt( $evidence, 90, '…' ) ) . '</em>';
		}
		return $summary;
	}

	/**
	 * Persist the checkbox.
	 *
	 * @param array<string, mixed> $post       Attachment data.
	 * @param array<string, mixed> $attachment Form values.
	 * @return array<string, mixed>
	 */
	public static function attachment_save( array $post, array $attachment ): array {
		if ( ! isset( $post['ID'] ) ) {
			return $post;
		}
		$id = (int) $post['ID'];
		if ( ! empty( $attachment['transparai_ai'] ) ) {
			if ( ! TransparAI_Meta::is_flagged( $id ) ) {
				TransparAI_Meta::flag( $id, 'manual' );
			}
		} else {
			if ( TransparAI_Meta::is_flagged( $id ) ) {
				TransparAI_Meta::unflag( $id );
			}
			if ( isset( $attachment['transparai_human'] ) ) {
				$human = TransparAI_Meta::sanitize_human( wp_unslash( (string) $attachment['transparai_human'] ) );
				if ( '' === $human ) {
					TransparAI_Meta::unmark_human( $id );
				} elseif ( $human !== TransparAI_Meta::human_type( $id ) ) {
					TransparAI_Meta::mark_human( $id, $human, 'manual' );
				}
			}
		}
		if ( isset( $attachment['transparai_badge_pos'] ) ) {
			$position = TransparAI_Meta::sanitize_badge_pos( $attachment['transparai_badge_pos'] );
			if ( '' === $position ) {
				delete_post_meta( $id, TransparAI_Meta::KEY_BADGE_POS );
			} else {
				update_post_meta( $id, TransparAI_Meta::KEY_BADGE_POS, $position );
			}
		}
		if ( isset( $attachment['transparai_generator'] ) ) {
			$generator = sanitize_text_field( wp_unslash( (string) $attachment['transparai_generator'] ) );
			if ( '' === $generator ) {
				delete_post_meta( $id, TransparAI_Meta::KEY_GENERATOR );
			} else {
				update_post_meta( $id, TransparAI_Meta::KEY_GENERATOR, $generator );
			}
		}
		return $post;
	}

	/**
	 * Expose flag state to the media grid JS.
	 *
	 * @param array<string, mixed> $response   JS attachment model.
	 * @param WP_Post              $attachment Attachment.
	 * @return array<string, mixed>
	 */
	public static function prepare_js( array $response, WP_Post $attachment ): array {
		$response['traiFlag']     = TransparAI_Meta::is_flagged( (int) $attachment->ID );
		$response['traiDetected'] = TransparAI_Meta::is_detected( (int) $attachment->ID );
		$response['traiHuman']    = TransparAI_Meta::is_human( (int) $attachment->ID );
		return $response;
	}

	/**
	 * Grid filter (media modal AJAX query).
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return array<string, mixed>
	 */
	public static function ajax_filter( array $args ): array {
		if ( isset( $_REQUEST['query']['transparai_filter'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter of the media grid query.
			$value = sanitize_key( wp_unslash( (string) $_REQUEST['query']['transparai_filter'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
			$query = TransparAI_Meta::meta_query( $value );
			if ( null !== $query ) {
				$args['meta_query'] = $query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- user-requested library filter.
			}
		}
		return $args;
	}

	/**
	 * AJAX endpoint for the grid bulk buttons and the review actions.
	 */
	public static function ajax_bulk(): void {
		check_ajax_referer( 'transparai_bulk' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'transparai' ) ), 403 );
		}
		$ids    = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$action = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( (string) $_POST['op'] ) ) : '';
		if ( ! in_array( $action, array( 'flag', 'unflag', 'confirm', 'dismiss', 'human_capture', 'human_creation', 'human_remove' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown action.', 'transparai' ) ), 400 );
		}
		$count = TransparAI_Meta::bulk_apply( $ids, $action );

		/*
		 * A write into the file can fail while the label itself is set (a
		 * read-only uploads directory is the common case). Without this the
		 * screen looks like everything worked and the mismatch only shows up
		 * after a reload, which is exactly when nobody looks.
		 */
		$write_errors = 0;
		foreach ( $ids as $id ) {
			if ( '' !== (string) get_post_meta( (int) $id, TransparAI_Meta::KEY_WRITE_ERROR, true ) ) {
				++$write_errors;
			}
		}

		wp_send_json_success(
			array(
				'count'       => $count,
				'writeErrors' => $write_errors,
			)
		);
	}

	/**
	 * What the plugin knows about one file, as HTML for the details panel.
	 *
	 * The label state in WordPress and the declaration inside the file can drift
	 * apart (an optimizer stripped it, a format cannot carry it, a write failed),
	 * and until now nothing in the admin showed which of the two you were looking
	 * at. This reads the files and says it plainly.
	 */
	public static function ajax_inspect(): void {
		check_ajax_referer( 'transparai_bulk' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'transparai' ) ), 403 );
		}

		$attachment_id = isset( $_POST['attachment'] ) ? absint( wp_unslash( $_POST['attachment'] ) ) : 0;
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment.', 'transparai' ) ), 400 );
		}

		wp_send_json_success( array( 'html' => self::inspect_html( $attachment_id ) ) );
	}

	/**
	 * Human-readable signature verdict.
	 */
	public static function c2pa_signature_label( string $sig, string $reason ): string {
		switch ( $sig ) {
			case 'trusted':
				return __( 'valid, signed with a certificate on the C2PA trust list', 'transparai' );
			case 'untrusted':
				return __( 'valid, but the signer is not on the C2PA trust list (a test, self-made or unlisted certificate)', 'transparai' );
			case 'invalid':
				switch ( $reason ) {
					case 'signature':
						return __( 'invalid, the signature does not match the manifest', 'transparai' );
					case 'assertion_hash':
					case 'assertion_missing':
					case 'assertion_reference':
						return __( 'invalid, a part of the manifest was changed after signing', 'transparai' );
					case 'certificate_expired':
						return __( 'invalid, the certificate was not valid at the time of signing', 'transparai' );
					case 'certificate_profile':
						return __( 'invalid, the certificate is not allowed to sign Content Credentials', 'transparai' );
					case 'time_stamp':
						return __( 'invalid, the time stamp does not hold', 'transparai' );
				}
				return __( 'invalid, the certificate chain does not hold', 'transparai' );
		}
		if ( 'unknown_alg' === $reason ) {
			return __( 'not checkable, unknown signature algorithm', 'transparai' );
		}
		if ( 'crypto_unavailable' === $reason ) {
			return __( 'not checkable, the server lacks the OpenSSL or sodium functions', 'transparai' );
		}
		return __( 'not checked', 'transparai' );
	}

	/**
	 * Human-readable data hash state.
	 */
	public static function c2pa_hash_label( string $hash, string $reason ): string {
		switch ( $hash ) {
			case 'match':
				return __( 'yes, the manifest was written for exactly these bytes', 'transparai' );
			case 'mismatch':
				if ( in_array( $reason, array( 'store_not_excluded', 'exclusion_beyond_store', 'exclusion_not_allowed', 'nothing_hashed' ), true ) ) {
					return __( 'no, the manifest leaves image data out of its hash, so it does not bind these pixels', 'transparai' );
				}
				return __( 'no, the image was changed after signing or the manifest was copied from another file', 'transparai' );
		}
		switch ( $reason ) {
			case 'no_hash_data':
				return __( 'not checkable, the manifest has no data hash (an update manifest)', 'transparai' );
			case 'box_hash':
				return __( 'not checkable, this kind of hash is only read in JPEG files', 'transparai' );
			case 'multi_part':
				return __( 'not checkable, the file consists of several parts and one of them may have been removed', 'transparai' );
			case 'unknown_alg':
				return __( 'not checkable, unknown hash algorithm', 'transparai' );
			case 'bmff':
				return __( 'not checked for video and ISO-BMFF containers', 'transparai' );
			case 'too_large':
				return __( 'not checked, the file is larger than 64 MB', 'transparai' );
		}
		return __( 'not checkable, the manifest could not be read completely', 'transparai' );
	}

	/**
	 * Escaped markup of the inspection panel.
	 */
	private static function inspect_html( int $attachment_id ): string {
		$data    = TransparAI_Writer::inspect( $attachment_id );
		$flagged = '' !== TransparAI_Writer::expected_token( $attachment_id );
		$human   = TransparAI_Meta::human_type( $attachment_id );
		$html    = '';

		/*
		 * A file only "misses" the declaration once the attachment is labeled.
		 * Without the label there is nothing to write, so the same finding is
		 * the normal state and must not read like a defect.
		 */
		$html .= '<div class="trai-inspect-section"><p class="trai-inspect-lead">'
			. esc_html(
				'' !== $human
					/* translators: %s: IPTC digital source type token. */
					? sprintf( __( 'This attachment is declared as not AI-made (%s). The declaration is written into files that carry no other digital source type.', 'transparai' ), $human )
					: ( $flagged
						? __( 'This attachment is labeled as AI-generated, so every file below should carry the declaration.', 'transparai' )
						: __( 'This attachment is not labeled as AI-generated. Nothing is written into its files, and no declaration is expected below.', 'transparai' ) )
			)
			. '</p></div>';

		$html .= '<div class="trai-inspect-section"><h4>' . esc_html__( 'Files', 'transparai' ) . '</h4><ul class="trai-inspect-files">';
		foreach ( $data['files'] as $file ) {
			if ( null === $file['marked'] ) {
				$state = __( 'format cannot carry the declaration', 'transparai' );
				$tone  = 'na';
			} elseif ( $file['marked'] ) {
				$state = __( 'declaration present', 'transparai' );
				$tone  = 'ok';
			} elseif ( $flagged ) {
				$state = __( 'declaration missing', 'transparai' );
				$tone  = 'missing';
			} else {
				$state = __( 'no declaration', 'transparai' );
				$tone  = 'na';
			}
			$html .= '<li><code>' . esc_html( $file['name'] ) . '</code>'
				. '<span class="trai-inspect-state trai-inspect-state--' . esc_attr( $tone ) . '">' . esc_html( $state ) . '</span>'
				. ( $file['c2pa'] ? '<span class="trai-inspect-state trai-inspect-state--cc">' . esc_html__( 'Content Credentials', 'transparai' ) . '</span>' : '' )
				. '</li>';
		}
		if ( array() === $data['files'] ) {
			$html .= '<li>' . esc_html__( 'No readable file found for this attachment.', 'transparai' ) . '</li>';
		}
		$html .= '</ul>';

		/*
		 * WordPress re-encodes every size variant, which drops the C2PA
		 * manifest of the original. That loss is a fact worth knowing for an
		 * Article 50 record, so it is named here instead of hiding in the list.
		 */
		$with_cc = count( array_filter( array_column( $data['files'], 'c2pa' ) ) );
		if ( $with_cc > 0 && $with_cc < count( $data['files'] ) ) {
			$html .= '<p class="trai-inspect-note">' . esc_html(
				sprintf(
					/* translators: 1: number of files without Content Credentials, 2: total number of files. */
					__( 'Content Credentials are present in the original, but %1$d of %2$d files (the size variants WordPress generates) do not carry the manifest. The digital source type this plugin writes into every file is not affected.', 'transparai' ),
					count( $data['files'] ) - $with_cc,
					count( $data['files'] )
				)
			) . '</p>';
		}
		if ( true === TransparAI_Repair::changed_since_scan( $attachment_id ) ) {
			$html .= '<p class="trai-inspect-note trai-inspect-note--warn">' . esc_html__( 'The files changed since the last detection scan. Use Re-check to look at them again.', 'transparai' ) . '</p>';
		}
		$html .= '</div>';

		$c2pa = TransparAI_Meta::c2pa( $attachment_id );
		if ( null !== $c2pa ) {
			$html .= '<div class="trai-inspect-section"><h4>' . esc_html__( 'Content Credentials (C2PA)', 'transparai' ) . '</h4><ul class="trai-inspect-c2pa">';
			$html .= '<li>' . esc_html__( 'Signature:', 'transparai' ) . ' <strong>' . esc_html( self::c2pa_signature_label( (string) ( $c2pa['sig'] ?? '' ), (string) ( $c2pa['sig_reason'] ?? '' ) ) ) . '</strong></li>';
			$html .= '<li>' . esc_html__( 'Manifest matches the file bytes:', 'transparai' ) . ' <strong>' . esc_html( self::c2pa_hash_label( (string) ( $c2pa['hash'] ?? '' ), (string) ( $c2pa['reason'] ?? '' ) ) ) . '</strong></li>';
			foreach ( array(
				'signer_cn' => __( 'Signer', 'transparai' ),
				'signer_o'  => __( 'Organisation', 'transparai' ),
				'issuer'    => __( 'Certificate issued by', 'transparai' ),
				'generator' => __( 'Claim generator', 'transparai' ),
				'when'      => __( 'Action time in the manifest', 'transparai' ),
			) as $key => $label ) {
				if ( '' !== (string) ( $c2pa[ $key ] ?? '' ) ) {
					$html .= '<li>' . esc_html( $label ) . ': ' . esc_html( (string) $c2pa[ $key ] ) . '</li>';
				}
			}
			if ( '' !== (string) ( $c2pa['tst'] ?? '' ) ) {
				$html .= '<li>' . esc_html(
					sprintf(
						/* translators: 1: date and time (UTC), 2: name of the time stamp authority. */
						! empty( $c2pa['tsa_trusted'] ) ? __( 'Time stamp: %1$s UTC by %2$s (on the C2PA time stamp list)', 'transparai' ) : __( 'Time stamp: %1$s UTC by %2$s (not on the C2PA time stamp list)', 'transparai' ),
						str_replace( array( 'T', 'Z' ), array( ' ', '' ), (string) $c2pa['tst'] ),
						(string) ( $c2pa['tsa'] ?? '' )
					)
				) . '</li>';
			}
			$html .= '</ul><p class="trai-inspect-note">' . esc_html__( 'Checked on your server: the signature, the hashes of every part of the manifest, the certificate chain against the C2PA trust list and a time stamp. Certificate revocation is not checked.', 'transparai' ) . '</p></div>';
		}

		if ( null === $c2pa && '' !== $data['cloud'] ) {
			$html .= '<div class="trai-inspect-section"><h4>' . esc_html__( 'Content Credentials stored online', 'transparai' ) . '</h4><p>'
				. esc_html__( 'The file only points to a manifest on another server. This plugin does not fetch it, and the reference alone does not say whether AI was used.', 'transparai' )
				. '</p><p><code class="trai-inspect-term">' . esc_html( $data['cloud'] ) . '</code></p></div>';
		}

		$html .= '<div class="trai-inspect-section"><h4>' . esc_html__( 'Digital source type in the main file', 'transparai' ) . '</h4>';
		if ( array() === $data['terms'] ) {
			$html .= '<p>' . esc_html__( 'None declared.', 'transparai' ) . '</p>';
		} else {
			$html .= '<p><code class="trai-inspect-term">' . esc_html( implode( ', ', $data['terms'] ) ) . '</code></p>';
		}
		$html .= '</div>';

		$evidence = (string) get_post_meta( $attachment_id, TransparAI_Meta::KEY_EVIDENCE, true );
		if ( '' !== $evidence ) {
			$html .= '<div class="trai-inspect-section"><h4>' . esc_html__( 'Detection evidence', 'transparai' ) . '</h4>';
			$html .= '<p>' . esc_html( $evidence ) . '</p></div>';
		}

		$history = TransparAI_Meta::history( $attachment_id );
		if ( array() !== $history ) {
			$html .= '<div class="trai-inspect-section"><h4>' . esc_html__( 'History', 'transparai' ) . '</h4><ul class="trai-inspect-history">';
			foreach ( array_reverse( $history ) as $entry ) {
				$when = 0 === $entry['t'] ? '' : gmdate( 'Y-m-d H:i', $entry['t'] ) . ' UTC';
				if ( 0 === $entry['u'] ) {
					$who = __( 'system', 'transparai' );
				} elseif ( '' !== $entry['n'] ) {
					$who = $entry['n'];
				} else {
					$who = get_userdata( $entry['u'] )->display_name ?? '#' . $entry['u'];
				}
				$detail = array_filter(
					array(
						/* translators: %s: previous declaration state (ai, detected, human, dismissed). */
						'' === $entry['p'] ? '' : sprintf( __( 'from %s', 'transparai' ), $entry['p'] ),
						$entry['s'],
					)
				);
				$event  = array() === $detail ? $entry['e'] : $entry['e'] . ' (' . implode( ', ', $detail ) . ')';

				$html .= '<li><span class="trai-inspect-time">' . esc_html( $when ) . '</span>'
					. '<span class="trai-inspect-event">' . esc_html( $event ) . '</span>'
					. '<span class="trai-inspect-who">' . esc_html( $who ) . '</span></li>';
			}
			$html .= '</ul></div>';
		}

		$html .= '<div class="trai-inspect-section"><h4>' . esc_html__( 'XMP packet of the main file', 'transparai' ) . '</h4>';
		if ( '' === $data['xmp'] ) {
			$html .= '<p>' . esc_html__( 'This file carries no XMP block.', 'transparai' ) . '</p>';
		} else {
			$html .= '<pre class="trai-inspect-xmp">' . esc_html( mb_substr( $data['xmp'], 0, 4000 ) ) . '</pre>';
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Assets + inline data for the media modal / grid.
	 */
	public static function enqueue_media_assets(): void {
		wp_enqueue_style( 'transparai-admin', TRANSPARAI_PLUGIN_URL . 'assets/css/admin.css', array(), TRANSPARAI_VERSION . '.' . filemtime( TRANSPARAI_PLUGIN_DIR . 'assets/css/admin.css' ) );

		/* The short tile label ("AI"/"KI") is locale-dependent, so it is inlined. */
		wp_add_inline_style(
			'transparai-admin',
			'.attachment.trai-flag .thumbnail::after{content:"' . esc_attr( TransparAI_Frontend::badge_short_label() ) . '";}'
			. '.attachment.trai-detected .thumbnail::after{content:"' . esc_attr( TransparAI_Frontend::badge_short_label() ) . '?";}'
			. '.attachment.trai-human .thumbnail::after{content:"' . esc_attr( TransparAI_Frontend::human_short_label() ) . '";}'
		);

		wp_enqueue_script( 'transparai-admin', TRANSPARAI_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery', 'media-views' ), TRANSPARAI_VERSION . '.' . filemtime( TRANSPARAI_PLUGIN_DIR . 'assets/js/admin.js' ), true );
		self::localize_admin();
	}

	/**
	 * Nonces and strings for admin.js. Every surface that loads the script
	 * (media modal/grid, the attachment edit screen and the settings page)
	 * hands it the same data: wp_localize_script() replaces a previously
	 * registered object instead of merging into it, so two different label
	 * sets on the same handle would leave one surface with missing strings.
	 */
	public static function localize_admin(): void {
		wp_localize_script(
			'transparai-admin',
			'transparaiAdmin',
			array(
				'nonce'     => wp_create_nonce( 'transparai_bulk' ),
				'scanNonce' => wp_create_nonce( TransparAI_Scanner::NONCE ),
				'labels'    => self::js_labels(),
			)
		);
	}

	/**
	 * Localized strings shared by every admin.js surface.
	 *
	 * @return array<string, string>
	 */
	private static function js_labels(): array {
		return array(
			'filterAll'      => __( 'AI status: all', 'transparai' ),
			'filterOnly'     => __( 'Only AI-labeled', 'transparai' ),
			'filterDetected' => __( 'Detected, needs review', 'transparai' ),
			'filterNone'     => __( 'Without AI label', 'transparai' ),
			'filterHuman'    => __( 'Declared not AI (camera, human work)', 'transparai' ),
			'bulkOn'         => __( 'Mark as AI-generated', 'transparai' ),
			'bulkOff'        => __( 'Remove AI label', 'transparai' ),
			'selectFirst'    => __( 'Please select media first.', 'transparai' ),
			'updateFailed'   => __( 'Updating the AI label failed.', 'transparai' ),
			'updateDone'     => __( 'Changes saved.' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- reuse the translated core string.
			'recheckDone'    => __( 'Result', 'transparai' ),
			'recheckClean'   => __( 'No AI provenance signals found in the file.', 'transparai' ),
			'inspectShow'    => __( 'Show file metadata', 'transparai' ),
			'writeFailed'    => __( 'The label was set, but the metadata could not be written into the file. Check the write permissions of the uploads directory.', 'transparai' ),
			'inspectHide'    => __( 'Hide file metadata', 'transparai' ),
			/* translators: 1: number of files checked, 2: intact count, 3: stripped count, 4: count that could not be compared. */
			'deliverySample' => __( '%1$d checked: %2$d delivered with the declaration, %3$d without, %4$d not comparable.', 'transparai' ),
			/* translators: 1: processed count, 2: flagged count, 3: queued count, 4: skipped count. */
			'scanProgress'   => __( '%1$d scanned, %2$d auto-labeled, %3$d queued for review, %4$d skipped (already decided).', 'transparai' ),
			'scanDone'       => __( 'Scan complete.', 'transparai' ),
			'scanFailed'     => __( 'Scan request failed. You can restart to continue.', 'transparai' ),
		);
	}

	/**
	 * List view column.
	 *
	 * @param array<string, string> $cols Columns.
	 * @return array<string, string>
	 */
	public static function media_column( array $cols ): array {
		$cols['transparai'] = __( 'AI', 'transparai' );
		return $cols;
	}

	/**
	 * List view column content.
	 *
	 * @param string $col Column key.
	 * @param int    $id  Attachment ID.
	 */
	public static function media_column_content( string $col, int $id ): void {
		if ( 'transparai' !== $col ) {
			return;
		}
		if ( TransparAI_Meta::is_flagged( $id ) ) {
			$generator = TransparAI_Meta::get_generator( $id );
			echo '<span class="trai-list-badge" title="' . esc_attr( $generator ) . '">' . esc_html( TransparAI_Frontend::badge_short_label() ) . '</span>';
			if ( '' !== $generator ) {
				echo '<span class="trai-list-generator">' . esc_html( $generator ) . '</span>';
			}
		} elseif ( TransparAI_Meta::is_detected( $id ) ) {
			echo '<span class="trai-list-badge trai-list-badge--review" title="' . esc_attr__( 'Detected, needs review', 'transparai' ) . '">' . esc_html( TransparAI_Frontend::badge_short_label() ) . '?</span>';
		} elseif ( TransparAI_Meta::is_human( $id ) ) {
			echo '<span class="trai-list-badge trai-list-badge--human" title="' . esc_attr( TransparAI_Meta::human_type( $id ) ) . '">' . esc_html( TransparAI_Frontend::human_short_label() ) . '</span>';
		}

		$c2pa = TransparAI_Meta::c2pa( $id );
		if ( null !== $c2pa ) {
			$hash  = (string) ( $c2pa['hash'] ?? '' );
			$sig   = (string) ( $c2pa['sig'] ?? '' );
			$state = 'unsupported';
			if ( 'mismatch' === $hash || 'invalid' === $sig ) {
				$state = 'mismatch';
			} elseif ( 'match' === $hash && 'trusted' === $sig ) {
				$state = 'match';
			}
			$title = trim( implode( ' · ', array_filter( array( (string) ( $c2pa['signer_cn'] ?? '' ), (string) ( $c2pa['signer_o'] ?? '' ), (string) ( $c2pa['generator'] ?? '' ) ) ) ) );
			echo '<span class="trai-list-c2pa trai-list-c2pa--' . esc_attr( $state ) . '" title="'
				. esc_attr( self::c2pa_signature_label( $sig, (string) ( $c2pa['sig_reason'] ?? '' ) ) . '. ' . self::c2pa_hash_label( $hash, (string) ( $c2pa['reason'] ?? '' ) ) . ( '' !== $title ? ' (' . $title . ')' : '' ) ) . '">C2PA</span>';
		}
		if ( true === TransparAI_Repair::changed_since_scan( $id ) ) {
			echo '<span class="trai-list-changed" title="' . esc_attr__( 'The files changed since the last detection scan.', 'transparai' ) . '">' . esc_html__( 'changed', 'transparai' ) . '</span>';
		}
		echo self::list_actions( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped markup built below.
	}

	/**
	 * Per-file controls, sharing decisions with attachment details.
	 */
	public static function list_actions( int $id ): string {
		$mime = (string) get_post_mime_type( $id );
		if ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id )
			|| ! ( str_starts_with( $mime, 'image/' ) || str_starts_with( $mime, 'video/' ) || str_starts_with( $mime, 'audio/' ) ) ) {
			return '';
		}
		if ( TransparAI_Meta::is_flagged( $id ) ) {
			$actions = array( 'unflag' => __( 'Remove AI label', 'transparai' ) );
		} elseif ( TransparAI_Meta::is_detected( $id ) ) {
			$actions = array(
				'confirm' => __( 'Confirm AI label', 'transparai' ),
				'dismiss' => __( 'Not AI, dismiss', 'transparai' ),
			);
		} else {
			$actions = array( 'flag' => __( 'Mark as AI-generated', 'transparai' ) );
		}
		if ( TransparAI_Meta::is_human( $id ) ) {
			$actions['human_remove'] = __( 'Remove "not AI" declaration', 'transparai' );
		}
		$html = '<div class="trai-list-actions" data-id="' . esc_attr( (string) $id ) . '">';
		foreach ( $actions as $op => $label ) {
			$html .= '<button type="button" class="button-link trai-list-action" data-op="' . esc_attr( $op ) . '">' . esc_html( $label ) . '</button>';
		}
		// phpcs:disable WordPress.WP.I18n.MissingArgDomain -- reuse the translated core Edit label.
		$html .= '<a class="trai-list-edit" href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">'
			. esc_html__( 'Edit' ) . ' (' . esc_html__( 'AI content', 'transparai' ) . ')</a>';
		// phpcs:enable WordPress.WP.I18n.MissingArgDomain
		$html .= '<button type="button" class="button-link trai-list-action" data-op="recheck">'
			. esc_html__( 'Re-check file metadata', 'transparai' ) . '</button></div>';
		if ( '' !== (string) get_post_meta( $id, TransparAI_Meta::KEY_WRITE_ERROR, true ) ) {
			$html .= '<span class="trai-write-error">'
				. esc_html__( 'The file metadata could not be updated (file not writable). The label state in WordPress and the metadata inside the file may differ.', 'transparai' ) . '</span>';
		}
		return $html;
	}

	/** Apply one list decision and return freshly rendered column content. */
	public static function ajax_media_action(): void {
		check_ajax_referer( 'transparai_bulk' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'transparai' ) ), 403 );
		}
		$id   = isset( $_POST['attachment'] ) ? absint( wp_unslash( $_POST['attachment'] ) ) : 0;
		$post = get_post( $id );
		if ( ! $id || ! $post || 'attachment' !== $post->post_type || ! self::applies( $post ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment.', 'transparai' ) ), 403 );
		}
		$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( (string) $_POST['op'] ) ) : '';
		if ( ! in_array( $op, array( 'flag', 'unflag', 'confirm', 'dismiss', 'human_remove', 'recheck' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown action.', 'transparai' ) ), 400 );
		}
		if ( in_array( $op, array( 'confirm', 'dismiss' ), true ) && ! TransparAI_Meta::is_detected( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Detected, needs review', 'transparai' ) ), 409 );
		}
		if ( 'recheck' === $op ) {
			// An explicit re-check lifts a previous dismissal, like the details panel.
			delete_post_meta( $id, TransparAI_Meta::KEY_DISMISSED );
			$scan = TransparAI_Scanner::scan_attachment( $id );
			if ( 'unreadable' === $scan['status'] ) {
				wp_send_json_error( array( 'message' => __( 'Updating the AI label failed.', 'transparai' ) ), 422 );
			}
		} else {
			TransparAI_Meta::bulk_apply( array( $id ), $op );
		}
		ob_start();
		self::media_column_content( 'transparai', $id );
		$html = (string) ob_get_clean();
		wp_send_json_success(
			array(
				'html'    => $html,
				'message' => 'recheck' === $op && 'clean' === $scan['status']
					? __( 'No AI provenance signals found in the file.', 'transparai' )
					: __( 'Changes saved.' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- translated core string.
			)
		);
	}

	/**
	 * List view filter dropdown.
	 */
	public static function list_filter_dropdown( string $post_type ): void {
		if ( 'attachment' !== $post_type ) {
			return;
		}
		$value = isset( $_GET['transparai_filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['transparai_filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		echo '<select name="transparai_filter" aria-label="' . esc_attr__( 'Filter by AI status', 'transparai' ) . '">'
			. '<option value=""' . selected( $value, '', false ) . '>' . esc_html__( 'AI status: all', 'transparai' ) . '</option>'
			. '<option value="1"' . selected( $value, '1', false ) . '>' . esc_html__( 'Only AI-labeled', 'transparai' ) . '</option>'
			. '<option value="detected"' . selected( $value, 'detected', false ) . '>' . esc_html__( 'Detected, needs review', 'transparai' ) . '</option>'
			. '<option value="human"' . selected( $value, 'human', false ) . '>' . esc_html__( 'Declared not AI (camera, human work)', 'transparai' ) . '</option>'
			. '<option value="0"' . selected( $value, '0', false ) . '>' . esc_html__( 'Without AI label', 'transparai' ) . '</option>'
			. '</select>';
	}

	/**
	 * Apply the list filter to the main query.
	 */
	public static function list_filter_query( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || 'attachment' !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( isset( $_GET['transparai_filter'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
			$meta_query = TransparAI_Meta::meta_query( sanitize_key( wp_unslash( (string) $_GET['transparai_filter'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
			if ( null !== $meta_query ) {
				$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- user-requested library filter.
			}
		}
		if ( 'transparai' === $query->get( 'orderby' ) ) {
			add_filter( 'posts_clauses', array( self::class, 'sort_clauses' ), 10, 2 );
		}
	}

	/**
	 * Sort by label state: labeled, in review, declared not AI, nothing.
	 *
	 * The flags are deleted rather than set to '0', so a meta_key sort would
	 * drop every unlabeled file from the list, and meta_query EXISTS clauses
	 * join without the key and order by whichever meta row comes first. Three
	 * keyed LEFT JOINs give every attachment one rank instead.
	 *
	 * @param array<string, string> $clauses Query clauses.
	 * @param WP_Query              $query   The query.
	 * @return array<string, string>
	 */
	public static function sort_clauses( array $clauses, WP_Query $query ): array {
		global $wpdb;
		remove_filter( 'posts_clauses', array( self::class, 'sort_clauses' ), 10 );
		if ( ! $query->is_main_query() ) {
			return $clauses;
		}
		$order = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';

		$clauses['join']   .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->postmeta} AS trai_ai ON ( trai_ai.post_id = {$wpdb->posts}.ID AND trai_ai.meta_key = %s )"
			. " LEFT JOIN {$wpdb->postmeta} AS trai_det ON ( trai_det.post_id = {$wpdb->posts}.ID AND trai_det.meta_key = %s )"
			. " LEFT JOIN {$wpdb->postmeta} AS trai_hum ON ( trai_hum.post_id = {$wpdb->posts}.ID AND trai_hum.meta_key = %s )",
			TransparAI_Meta::KEY_FLAG,
			TransparAI_Meta::KEY_DETECTED,
			TransparAI_Meta::KEY_HUMAN
		);
		$clauses['groupby'] = "{$wpdb->posts}.ID";
		$clauses['orderby'] = "CASE WHEN trai_ai.meta_id IS NOT NULL THEN 3 WHEN trai_det.meta_id IS NOT NULL THEN 2 WHEN trai_hum.meta_id IS NOT NULL THEN 1 ELSE 0 END {$order}, {$wpdb->posts}.post_date DESC";
		return $clauses;
	}

	/**
	 * The AI column sorts by label state.
	 *
	 * @param array<string, string> $columns Sortable columns.
	 * @return array<string, string>
	 */
	public static function sortable_column( array $columns ): array {
		$columns['transparai'] = 'transparai';
		return $columns;
	}

	/**
	 * List view and attachment edit screen assets.
	 */
	public static function enqueue_list_assets( string $hook ): void {
		$is_attachment_edit = 'post.php' === $hook && 'attachment' === get_post_type( absint( $_GET['post'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		if ( 'upload.php' === $hook || $is_attachment_edit ) {
			wp_enqueue_style( 'transparai-admin', TRANSPARAI_PLUGIN_URL . 'assets/css/admin.css', array(), TRANSPARAI_VERSION . '.' . filemtime( TRANSPARAI_PLUGIN_DIR . 'assets/css/admin.css' ) );
		}
		if ( 'upload.php' === $hook || $is_attachment_edit ) {
			wp_enqueue_script( 'transparai-admin', TRANSPARAI_PLUGIN_URL . 'assets/js/admin.js', array( 'jquery' ), TRANSPARAI_VERSION . '.' . filemtime( TRANSPARAI_PLUGIN_DIR . 'assets/js/admin.js' ), true );
			self::localize_admin();
		}
	}

	/**
	 * Native bulk actions (list view).
	 *
	 * @param array<string, string> $actions Actions.
	 * @return array<string, string>
	 */
	public static function bulk_actions( array $actions ): array {
		$actions['transparai_flag']    = __( 'Mark as AI-generated', 'transparai' );
		$actions['transparai_unflag']  = __( 'Remove AI label', 'transparai' );
		$actions['transparai_confirm'] = __( 'Confirm detected AI label', 'transparai' );
		$actions['transparai_dismiss'] = __( 'Dismiss detected AI label', 'transparai' );
		$actions['transparai_capture'] = __( 'Declare as camera photo (not AI)', 'transparai' );
		$actions['transparai_human']   = __( 'Declare as human work (not AI)', 'transparai' );
		$actions['transparai_unhuman'] = __( 'Remove "not AI" declaration', 'transparai' );
		return $actions;
	}

	/**
	 * Handle a native bulk action.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action key.
	 * @param array  $ids      Attachment IDs.
	 */
	public static function handle_bulk( string $redirect, string $action, array $ids ): string {
		$map = array(
			'transparai_flag'    => 'flag',
			'transparai_unflag'  => 'unflag',
			'transparai_confirm' => 'confirm',
			'transparai_dismiss' => 'dismiss',
			'transparai_capture' => 'human_capture',
			'transparai_human'   => 'human_creation',
			'transparai_unhuman' => 'human_remove',
		);
		if ( ! isset( $map[ $action ] ) ) {
			return $redirect;
		}
		$count = TransparAI_Meta::bulk_apply( array_map( 'intval', $ids ), $map[ $action ] );
		return add_query_arg( 'transparai_bulk_done', $count, $redirect );
	}

	/**
	 * Success notice after a bulk action.
	 */
	public static function bulk_notice(): void {
		if ( ! isset( $_REQUEST['transparai_bulk_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only success notice.
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}
		$count = absint( wp_unslash( $_REQUEST['transparai_bulk_done'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only success notice.
		echo '<div class="notice notice-success is-dismissible"><p>'
			/* translators: %d: number of updated media files. */
			. esc_html( sprintf( _n( 'AI label updated for %d media file.', 'AI label updated for %d media files.', $count, 'transparai' ), $count ) )
			. '</p></div>';
	}
}
