<?php
namespace Easy_MCP_AI_Code_Tools;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Availability {

    const PRODUCTION = 'This site looks like a production site, and the Code Tools add-on runs on staging, development and local sites only. To allow it here, set EASY_MCP_AI_DEV_MODE_TOOLS to true in wp-config.php.';

    const OTHER_SITE = 'The Code Tools add-on was set up on another site address, so its tools are off on this one. An administrator can bind it to this site from the notice in wp-admin, or with `wp easy-mcp-ai-code-tools bind`.';

    const NOT_BOUND = 'The Code Tools add-on is not bound to this site\'s address yet, so its tools are off. An administrator can bind it from the notice in wp-admin, or with `wp easy-mcp-ai-code-tools bind`.';

    public static function answer( $name, $answer ): void {
        if ( ! in_array( $name, Plugin::TOOL_NAMES, true ) || ! is_object( $answer ) || ! method_exists( $answer, 'refuse' ) ) {
            return;
        }
        $refusal = self::refusal();
        if ( null !== $refusal ) {
            $answer->refuse( $refusal['reason'], $refusal['setting'], $refusal['source'] );
        }
    }

    public static function refusal(): ?array {
        if ( Environment::override_on() ) {
            return null;
        }
        if ( ! Environment::is_non_production() ) {
            return array(
                'reason'  => self::PRODUCTION,
                'setting' => Environment::OVERRIDE,
                'source'  => 'constant',
            );
        }
        if ( ! Site_Lock::holds() ) {
            return array(
                'reason'  => Site_Lock::is_set() ? self::OTHER_SITE : self::NOT_BOUND,
                'setting' => Site_Lock::OPTION,
                'source'  => 'option',
            );
        }
        return null;
    }
}
