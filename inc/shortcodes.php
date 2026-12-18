<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safely merge an allowlisted subset of legacy `query="..."` shortcode parameters
 * without ever permitting private/draft/passworded post disclosure or arbitrary meta/tax queries.
 */
function pulse_press_parse_safe_shortcode_query( $raw_query, $base_args ) {
	if ( empty( $raw_query ) || ! is_string( $raw_query ) ) {
		return $base_args;
	}
	$parsed = wp_parse_args( html_entity_decode( $raw_query, ENT_QUOTES, 'UTF-8' ) );
	$allowed_orderby = array( 'date', 'title', 'ID', 'modified', 'comment_count', 'meta_value_num', 'meta_value', 'menu_order' );

	if ( isset( $parsed['cat'] ) && '' !== $parsed['cat'] ) {
		$base_args['cat'] = intval( $parsed['cat'] );
	}
	if ( ! empty( $parsed['category_name'] ) ) {
		$base_args['category_name'] = sanitize_text_field( $parsed['category_name'] );
	}
	if ( ! empty( $parsed['tag'] ) ) {
		$base_args['tag'] = sanitize_text_field( $parsed['tag'] );
	}
	if ( ! empty( $parsed['tag_id'] ) ) {
		$base_args['tag_id'] = absint( $parsed['tag_id'] );
	}
	if ( ! empty( $parsed['author'] ) ) {
		$base_args['author'] = intval( $parsed['author'] );
	}
	if ( ! empty( $parsed['author_name'] ) ) {
		$base_args['author_name'] = sanitize_user( $parsed['author_name'] );
	}
	if ( ! empty( $parsed['posts_per_page'] ) || ! empty( $parsed['showposts'] ) ) {
		$req_num = ! empty( $parsed['posts_per_page'] ) ? absint( $parsed['posts_per_page'] ) : absint( $parsed['showposts'] );
		if ( $req_num > 0 ) {
			$base_args['posts_per_page'] = min( $req_num, 50 );
		}
	}
	if ( ! empty( $parsed['orderby'] ) && in_array( $parsed['orderby'], $allowed_orderby, true ) ) {
		$base_args['orderby'] = $parsed['orderby'];
	}
	if ( ! empty( $parsed['order'] ) && in_array( strtoupper( $parsed['order'] ), array( 'ASC', 'DESC' ), true ) ) {
		$base_args['order'] = strtoupper( $parsed['order'] );
	}
	foreach ( array( 'year', 'monthnum', 'day' ) as $date_key ) {
		if ( ! empty( $parsed[ $date_key ] ) ) {
			$base_args[ $date_key ] = absint( $parsed[ $date_key ] );
		}
	}

	// Always enforce public post constraints
	$base_args['post_type']     = 'post';
	$base_args['post_status']   = 'publish';
	$base_args['post_password'] = '';
	return $base_args;
}

# the list of shortcodes
add_shortcode( 'leaderboard', 'pulse_press_leaderboard' );

function pulse_press_leaderboard( $atts ) {

	$sc_atts = shortcode_atts(
		array(
			'num'           => null,
			'query'         => '',
			'category_name' => '',
			'tag'           => '',
			'author_name'   => '',
			'html'          => '',
			'before'        => '',
			'after'         => '',
		),
		$atts
	);

	$num = ( null === $sc_atts['num'] || '' === $sc_atts['num'] ) ? absint( get_option( 'posts_per_page', 10 ) ) : absint( $sc_atts['num'] );
	$num = $num > 0 ? min( $num, 50 ) : 10;

	$query_args = array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'post_password'  => '',
		'posts_per_page' => $num,
		'meta_key'       => 'updates_votes',
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	);

	$query_args = pulse_press_parse_safe_shortcode_query( $sc_atts['query'], $query_args );

	if ( '' !== $sc_atts['category_name'] ) {
		$query_args['category_name'] = sanitize_text_field( $sc_atts['category_name'] );
	}
	if ( '' !== $sc_atts['tag'] ) {
		$query_args['tag'] = sanitize_text_field( $sc_atts['tag'] );
	}
	if ( '' !== $sc_atts['author_name'] ) {
		$query_args['author_name'] = sanitize_user( $sc_atts['author_name'] );
	}

	$lb_query = new WP_Query( $query_args );

	$html  = wp_kses_post( $sc_atts['before'] ) . wp_kses_post( $sc_atts['html'] );
	$html .= '<ul class="pp_leaderboard">';
	while ( $lb_query->have_posts() ) :
		$lb_query->the_post();
		$sum = pulse_press_sum_votes( get_the_ID() );
		if ( ! $sum ) {
			$sum = 0;
		}
		$html .= '<li><span class="pp_total_votes">' . intval( $sum ) . '</span> <span class="pp_for">for</span> ';
		$html .= '<a class="pp_permalink" href="' . esc_url( get_permalink() ) . '" title="' . esc_attr( get_the_title() ) . '" >' . esc_html( get_the_title() ) . '</a> ';
		$html .= '<span class="pp_author">by <a href="' . esc_url( get_author_posts_url( get_the_author_meta( 'ID' ) ) ) . '">' . esc_html( get_the_author() ) . '</a></span>';
		$html .= '</li>';
	endwhile;
	$html .= '</ul>' . wp_kses_post( $sc_atts['after'] );

	wp_reset_postdata();
	return $html;
}

add_shortcode( 'latest-posts', 'pulse_press_reporter' );

function pulse_press_reporter( $atts ) {

	$sc_atts = shortcode_atts(
		array(
			'before_author'  => '',
			'before_date'    => '',
			'before_excerpt' => '',
			'num'            => null,
			'query'          => '',
			'category_name'  => '',
			'tag'            => '',
			'author_name'    => '',
			'html'           => '',
			'before'         => '',
			'after'          => '',
		),
		$atts
	);

	$num = ( null === $sc_atts['num'] || '' === $sc_atts['num'] ) ? absint( get_option( 'posts_per_page', 10 ) ) : absint( $sc_atts['num'] );
	$num = $num > 0 ? min( $num, 50 ) : 10;

	$args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'post_password'       => '',
		'ignore_sticky_posts' => true,
		'posts_per_page'      => $num,
		'order'               => 'DESC',
		'no_found_rows'       => true,
	);

	$args = pulse_press_parse_safe_shortcode_query( $sc_atts['query'], $args );

	if ( '' !== $sc_atts['category_name'] ) {
		$args['category_name'] = sanitize_text_field( $sc_atts['category_name'] );
	}
	if ( '' !== $sc_atts['tag'] ) {
		$args['tag'] = sanitize_text_field( $sc_atts['tag'] );
	}
	if ( '' !== $sc_atts['author_name'] ) {
		$args['author_name'] = sanitize_user( $sc_atts['author_name'] );
	}

	$lp_query = new WP_Query( $args );

	$before_author  = wp_kses_post( $sc_atts['before_author'] );
	$before_date    = wp_kses_post( $sc_atts['before_date'] );
	$before_excerpt = wp_kses_post( $sc_atts['before_excerpt'] );

	$html = wp_kses_post( $sc_atts['before'] ) . wp_kses_post( $sc_atts['html'] );
	while ( $lp_query->have_posts() ) :
		$lp_query->the_post();
		$html .= "<div class='latest-post'><h3 class='title'><a href='" . esc_url( get_permalink() ) . "'>" . esc_html( get_the_title() ) . '</a></h3>';
		$html .= "<span class='author'>" . $before_author . '<strong>' . get_the_author_link() . '</strong></span><br /> ';
		$html .= $before_date . "<span class='date'>" . esc_html( get_the_date() ) . "</span> at <span class='time'>" . esc_html( get_the_time() ) . ' </span> ';
		$html .= "<div class='excerpt'> " . $before_excerpt . get_the_excerpt() . '</div></div>';
	endwhile;
	$html .= wp_kses_post( $sc_atts['after'] );

	wp_reset_postdata();
	return $html;
}