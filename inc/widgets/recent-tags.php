<?php

class PulsePress_Recent_Tags extends WP_Widget {
	function __construct() {
		parent::__construct( false, __( 'PulsePress Recent Tags', 'pulse_press' ), array( 'description' => __( 'The tags from the latest posts.', 'pulse_press' )));
		$this->default_num_to_show = 35;
	}
	
	function form( $instance ) {
		$title = ( isset( $instance['title'] ) ) ? esc_attr( $instance['title'] ) : '';
		$title_id = $this->get_field_id( 'title' );
		$title_name = $this->get_field_name( 'title' );
		$num_to_show = ( isset( $instance['num_to_show'] ) ) ? esc_attr( $instance['num_to_show'] ) : $this->default_num_to_show;
		$num_to_show_id = $this->get_field_id( 'num_to_show' );
		$num_to_show_name = $this->get_field_name( 'num_to_show' );
		
?>
	<p>
		<label for="<?php echo $title_id ?>"><?php _e( 'Title:', 'pulse_press' ); ?> 
			<input type="text" class="widefat" id="<?php echo $title_id ?>" name="<?php echo $title_name ?>"
				value="<?php echo $title; ?>" />
		</label>
	</p>
	<p>
		<label for="<?php echo $num_to_show_id ?>"><?php _e( 'Number of tags to show:', 'pulse_press' ); ?> 
			<input type="text" class="widefat" id="<?php echo $num_to_show_id ?>" name="<?php echo $num_to_show_name ?>"
				value="<?php echo $num_to_show; ?>" />
		</label>
	</p>
<?php
	}
	
	function update( $new_instance, $old_instance ) {
		$new_instance['num_to_show'] = (int)$new_instance['num_to_show']? (int)$new_instance['num_to_show'] : $this->default_num_to_show;
		return $new_instance;
	}
	
	function widget( $args, $instance ) {
		extract( $args );
		
		$title = (isset( $instance['title'] ) && $instance['title'])? $instance['title'] : __( 'Recent tags', 'pulse_press' );
		$num_to_show = (isset( $instance['num_to_show'] ) && (int)$instance['num_to_show'])? (int)$instance['num_to_show'] : $this->default_num_to_show;
		
		$recent_tags = $this->recent_tags( $num_to_show );
		
		echo $before_widget . $before_title . esc_html( $title ) . $after_title;
		echo "\t<ul>\n";

		foreach( $recent_tags as $recent ):
	?>
		<li>
			<a class="rss" href="<?php echo esc_url( $recent['feed_link'] ); ?>">RSS</a>&nbsp;
			<a href="<?php echo esc_url( $recent['link'] ); ?>"><?php echo esc_html( $recent['tag']->name ); ?></a>&nbsp;
			(&nbsp;<?php echo number_format_i18n( $recent['tag']->count ); ?>&nbsp;)
		</li>
	<?php
	    endforeach;
	?>
	</ul>
	<p>
		<a class="allrss" href="<?php bloginfo( 'rss2_url' ); ?>"><?php _e( 'All Updates RSS', 'pulse_press' ); ?></a>
	</p>
	<?php
		echo $after_widget;
	}
	
	function recent_tags( $num_to_show ) {
		global $wpdb;
		$num_to_show = max( 1, min( absint( $num_to_show ), 100 ) );
		$cache = wp_cache_get( 'pulse_press_recent_tags', 'widget' );
		if ( !is_array( $cache ) ) {
			$cache = array();
		}
		if ( isset( $cache[$num_to_show] ) && is_array( $cache[$num_to_show] ) ) {
			return $cache[$num_to_show];
		}

		// Single bounded query instead of N+1 get_objects_in_term() per tag
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.count, MAX(tr.object_id) AS recent_post_id
				 FROM {$wpdb->terms} AS t
				 INNER JOIN {$wpdb->term_taxonomy} AS tt ON t.term_id = tt.term_id
				 INNER JOIN {$wpdb->term_relationships} AS tr ON tt.term_taxonomy_id = tr.term_taxonomy_id
				 INNER JOIN {$wpdb->posts} AS p ON p.ID = tr.object_id
				 WHERE tt.taxonomy = 'post_tag' AND tt.count > 0 AND p.post_status = 'publish'
				 GROUP BY t.term_id, t.name, t.slug, tt.count
				 ORDER BY recent_post_id DESC
				 LIMIT %d",
				$num_to_show
			)
		);

		$recent_tags = array();
		foreach ( $rows as $tag ) {
			$recent_tags[] = array(
				'tag'       => $tag,
				'link'      => get_tag_link( (int) $tag->term_id ),
				'feed_link' => get_tag_feed_link( (int) $tag->term_id ),
			);
		}
		$cache[$num_to_show] = $recent_tags;
		wp_cache_add( 'pulse_press_recent_tags', $cache, 'widget' );
		return $recent_tags;
	}
	
}

register_widget( 'PulsePress_Recent_Tags' );