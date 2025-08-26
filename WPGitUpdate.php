<?php
defined( 'ABSPATH' ) || exit;

if (!class_exists( 'WPGitUpdate'))
{
	class WPGitUpdate
    {
		public $plugin_slug;
		public $version;
		public $cache_key;
		public $cache_allowed;

		public function __construct()
        {
			$this->plugin_slug = plugin_basename( __DIR__ );
			$this->version = '0.1.0';
			$this->cache_key = 'WPGitUpdate_Update';
			$this->cache_allowed = false;

			add_filter('plugins_api', array( $this, 'info' ), 20, 3);
			add_filter('site_transient_update_plugins', array( $this, 'update' ));
			add_action('upgrader_process_complete', array( $this, 'purge' ), 10, 2);
		}

		public function getGithubVersion()
        {
			$remote = get_transient($this->cache_key);
			if(false === $remote || !$this->cache_allowed)
            {
				$remote = wp_remote_get(
					'https://api.github.com/repos/rhavin/WPGitUpdate/releases/latest',
					array(
						'timeout' => 10,
						'headers' => array(
							'Accept' => 'application/vnd.github+json'
						)
					)
				);
				if(
					is_wp_error($remote)
					|| 200 !== wp_remote_retrieve_response_code($remote)
					|| empty (wp_remote_retrieve_body($remote))
				) {
					return false;
				}
				set_transient( $this->cache_key, $remote, DAY_IN_SECONDS );
			}
			$ret = json_decode( wp_remote_retrieve_body( $remote ) );
			$ret->slug = $this->plugin_slug;
			$ret->version = $ret->tag_name;
			$ret->download_url = $ret->zipball_url;
			$ret->last_updated = $ret->published_at;
			$ret->author = $ret->author->login;
			$ret->author_profile = $ret->author->html_url;
		}

		function info($res, $action, $args)
        {
			if ('plugin_information' !== $action) {
				return $res;
			}
			if ($this->plugin_slug !== $args->slug ) {
				return $res;
			}
			$remote = $this->getGithubVersion();
			if (!$remote) {
				return $res;
			}

			$res = new stdClass();

			$res->name = $remote->name;
			$res->slug = $remote->slug;
			$res->version = $remote->version;
			$res->tested = $remote->tested;
			$res->requires = $remote->requires;
			$res->author = $remote->author;
			$res->author_profile = $remote->author_profile;
			$res->download_link = $remote->download_url;
			$res->trunk = $remote->download_url;
			$res->requires_php = $remote->requires_php;
			$res->last_updated = $remote->last_updated;

			$res->sections = array(
				'description' => $remote->sections->description,
				'installation' => $remote->sections->installation,
				'changelog' => $remote->sections->changelog
			);

			if( ! empty( $remote->banners ) ) {
				$res->banners = array(
					'low' => $remote->banners->low,
					'high' => $remote->banners->high
				);
			}
			return $res;
		}

		public function update( $transient )
        {
			if ( empty($transient->checked ) ) {
				return $transient;
			}
			$remote = $this->request();
			if(
				$remote
				&& version_compare( $this->version, $remote->version, '<' )
				&& version_compare( $remote->requires, get_bloginfo( 'version' ), '<=' )
				&& version_compare( $remote->requires_php, PHP_VERSION, '<' )
			) {
				$res = new stdClass();
				$res->slug = $this->plugin_slug;
				$res->plugin = plugin_basename( __FILE__ );
				$res->new_version = $remote->version;
				$res->tested = $remote->tested;
				$res->package = $remote->download_url;
				$transient->response[ $res->plugin ] = $res;
            }
            return $transient;
    	}
	    public function purge( $upgrader, $options ) {
        	if (
				$this->cache_allowed
				&& 'update' === $options['action']
				&& 'plugin' === $options[ 'type' ]
			) {
				delete_transient($this->cache_key);
			}
		}
	}
	new WPGitUpdate();
}