<?php
defined( 'ABSPATH' ) || exit;

add_filter( 'comment_form_defaults', static function ( $args ) {
    $args['title_reply'] = 'دیدگاهتان را بنویسید';
    $args['label_submit'] = 'ثبت دیدگاه';
    $args['comment_notes_before'] = $args['comment_notes_after'] = '';
    return $args;
} );

// Keep the same fields for signed-in users, whose author fields WordPress skips.
add_filter( 'comment_form_fields', static function ( $fields ) {
    unset( $fields['author'], $fields['email'], $fields['url'], $fields['cookies'] );
    $fields['comment'] = <<<HTML
<div class="ch-contact"><label for="author">نام</label>
<input id="author" name="author" type="text" autocomplete="name" maxlength="245" required></div>
<div class="ch-contact"><label for="ch-phone">شماره تماس</label>
<input id="ch-phone" name="ch_phone" type="tel" dir="ltr" autocomplete="tel" maxlength="24" required aria-describedby="ch-private"></div>
<small id="ch-private">شماره تماس شما منتشر نمی‌شود.</small>
<div><label for="comment">متن دیدگاه</label>
<textarea id="comment" name="comment" rows="4" maxlength="65525" required placeholder="نظر یا تجربه‌تان را اینجا بنویسید…"></textarea></div>
HTML;
    return $fields;
}, 99 );

add_action( 'pre_comment_on_post', static function ( $post_id ) {
    $phone = strtr( sanitize_text_field( wp_unslash( $_POST['ch_phone'] ?? '' ) ), array_combine(
        preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ),
        str_split( '01234567890123456789' )
    ) );
    $phone = preg_replace( '/[\s()-]+/', '', $phone );
    $name = sanitize_text_field( wp_unslash( $_POST['author'] ?? '' ) );
    if ( '' === $name || ! preg_match( '/^\+?[0-9]{8,15}$/D', $phone ) ) {
        wp_die( 'نام و شماره تماس معتبر وارد کنید.', '', array( 'response' => 400, 'back_link' => true ) );
    }
    add_filter( 'pre_option_require_name_email', '__return_zero' );
    add_filter( 'preprocess_comment', static function ( $data ) use ( $phone, $name, $post_id ) {
        if ( (int) $data['comment_post_ID'] === (int) $post_id ) {
            $data['comment_author'] = wp_slash( $name );
            $data['comment_meta']['_ch_phone'] = $phone;
        }
        return $data;
    } );
} );
