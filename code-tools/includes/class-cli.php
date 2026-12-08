<?php
namespace Easy_MCP_AI_Code_Tools;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Cli {

    public function status(): void {
        if ( ! Plugin::contract_ok() ) {
            \WP_CLI::error( 'Easy MCP AI is not active in the matching version, so the add-on registers nothing.' );
        }
        $refusal = Availability::refusal();
        \WP_CLI::line( 'Non-production site: ' . ( Environment::is_non_production() ? 'yes' : 'no' ) );
        \WP_CLI::line( Environment::OVERRIDE . ': ' . ( Environment::override_on() ? 'on' : 'off' ) );
        \WP_CLI::line( 'Bound to this site: ' . ( Site_Lock::holds() ? 'yes' : 'no' ) );
        if ( null === $refusal ) {
            \WP_CLI::success( 'The tools can be used here once switched on.' );
            return;
        }
        \WP_CLI::warning( $refusal['reason'] );
    }

    public function bind(): void {
        if ( ! Site_Lock::bind() ) {
            \WP_CLI::error(
                '' === Site_Lock::address_hash()
                    ? 'This site\'s address could not be read. Easy MCP AI must be active.'
                    : 'The database did not keep the lock, so the add-on is not bound.'
            );
        }
        \WP_CLI::success( 'Bound to this site.' );
    }
}
