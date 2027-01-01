<?php
/**
 * Sidebar promo cards shared by the Abilities and Connection admin pages.
 *
 * Both pages render the same two cards in a right-hand column; only the UTM
 * campaign differs so clicks can be attributed to the originating screen.
 *
 * @package WSP_MCP
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Append UTM campaign parameters to an outbound wspmcp.com link so
 * clicks from the plugin admin are attributable in Google Analytics.
 *
 * @param string $url      Destination URL.
 * @param string $content  utm_content value identifying which card was clicked.
 * @param string $campaign utm_campaign value identifying the admin screen.
 * @return string URL with UTM parameters appended.
 */
function wsp_mcp_promo_url( $url, $content, $campaign ) {
    return add_query_arg(
        array(
            'utm_source'   => 'wsp_mcp_plugin',
            'utm_medium'   => 'plugin_admin',
            'utm_campaign' => $campaign,
            'utm_content'  => $content,
            'utm_term'     => WSP_MCP_VERSION,
        ),
        $url
    );
}

/**
 * CSS for the two-column layout and the promo cards.
 *
 * Appended to each page's own inline stylesheet so the class names stay
 * defined wherever the cards are rendered.
 *
 * @return string
 */
function wsp_mcp_promo_css() {
    return '
        /* Two columns on wide screens; the promo cards stack under the content below 1100px. */
        .wsp-layout{display:flex;align-items:flex-start;gap:20px}
        .wsp-main{flex:1;min-width:0;max-width:860px}
        .wsp-side{width:280px;flex-shrink:0;position:sticky;top:52px}
        @media screen and (max-width:1100px){
            .wsp-layout{display:block}
            .wsp-side{width:auto;max-width:860px;position:static;margin-top:20px}
        }
        .wsp-promo{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px;box-shadow:0 1px 2px rgba(0,0,0,.04)}
        .wsp-promo+.wsp-promo{margin-top:16px}
        .wsp-promo-icon{font-size:26px;line-height:1;margin-bottom:10px}
        .wsp-promo h2{margin:0 0 8px;font-size:15px;font-weight:700;color:#1d2327}
        .wsp-promo p{margin:0 0 14px;font-size:13px;line-height:1.6;color:#646970}
        .wsp-promo .button{width:100%;text-align:center}
        .wsp-cta{position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;gap:24px;flex-wrap:wrap;margin-bottom:24px;padding:22px 26px;border-radius:10px;background:linear-gradient(110deg,#0b2545,#134074);color:#fff}
        .wsp-cta-text{position:relative;flex:1 1 380px}
        .wsp-cta h2{margin:0 0 6px;font-size:20px;font-weight:700;line-height:1.35;color:#fff}
        .wsp-cta p{margin:0;font-size:14px;line-height:1.6;color:#dbe7f5}
        .wsp-cta-btn{position:relative;display:inline-block;padding:13px 26px;border-radius:8px;background:#ffc93c;color:#1d2327;font-size:15px;font-weight:700;text-decoration:none}
        .wsp-cta-btn:hover,.wsp-cta-btn:focus{background:#ffd666;color:#1d2327}
        .wsp-cta--holiday{background:linear-gradient(110deg,#7a0c1e,#b3182d 45%,#0f5132)}
        .wsp-cta--holiday p{color:#ffe9e9}
        .wsp-cta-badge{display:inline-block;margin-bottom:10px;padding:4px 12px;border-radius:20px;background:#fff;color:#b3182d;font-size:12px;font-weight:700}
        .wsp-cta-snow{position:absolute;inset:0;pointer-events:none}
        .wsp-cta-snow span{position:absolute;top:-24px;font-size:16px;color:#fff;opacity:.55;animation:wsp-cta-fall 9s linear infinite}
        .wsp-cta-snow span:nth-child(1){left:6%}
        .wsp-cta-snow span:nth-child(2){left:24%;animation-delay:-3s;font-size:22px}
        .wsp-cta-snow span:nth-child(3){left:45%;animation-delay:-6s}
        .wsp-cta-snow span:nth-child(4){left:63%;animation-delay:-1.5s;font-size:20px}
        .wsp-cta-snow span:nth-child(5){left:81%;animation-delay:-4.5s}
        .wsp-cta-snow span:nth-child(6){left:94%;animation-delay:-7.5s;font-size:22px}
        @keyframes wsp-cta-fall{to{transform:translateY(240px) rotate(180deg)}}
        @media (prefers-reduced-motion:reduce){.wsp-cta-snow{display:none}}
    ';
}

/**
 * Render the sidebar column containing the promo cards.
 *
 * @param string $campaign utm_campaign value for this screen.
 */
function wsp_mcp_render_promo_cards( $campaign ) {
    ?>
    <div class="wsp-side">
        <div class="wsp-promo">
            <div class="wsp-promo-icon">&#127916;</div>
            <h2><?php esc_html_e( 'Video Tutorials', 'wsp-mcp-ai-agents-connector' ); ?></h2>
            <p><?php esc_html_e( 'Check out our video tutorials for connecting your WordPress site with popular AI agents.', 'wsp-mcp-ai-agents-connector' ); ?></p>
            <a class="button button-secondary"
                href="<?php echo esc_url( wsp_mcp_promo_url( 'https://wspmcp.com/tutorials', 'tutorials_card', $campaign ) ); ?>"
                target="_blank"
                rel="noopener"><?php esc_html_e( 'Watch Tutorials', 'wsp-mcp-ai-agents-connector' ); ?></a>
        </div>

        <div class="wsp-promo">
            <div class="wsp-promo-icon">&#129520;</div>
            <h2><?php esc_html_e( '300+ Tools Available', 'wsp-mcp-ai-agents-connector' ); ?></h2>
            <p><?php esc_html_e( 'This plugin ships over 300 MCP tools across WordPress core and popular plugins. Browse the full list in our abilities directory.', 'wsp-mcp-ai-agents-connector' ); ?></p>
            <a class="button button-secondary"
                href="<?php echo esc_url( wsp_mcp_promo_url( 'https://wspmcp.com/abilities-directory', 'directory_card', $campaign ) ); ?>"
                target="_blank"
                rel="noopener"><?php esc_html_e( 'Browse All Tools', 'wsp-mcp-ai-agents-connector' ); ?></a>
        </div>
    </div>
    <?php
}

/**
 * End of the Christmas & New Year offer (midnight UTC after January 5, 2027).
 * After this the card goes back to the plain "book a free call" text by itself.
 */
define( 'WSP_MCP_HOLIDAY_OFFER_ENDS', '2027-01-06 00:00:00 UTC' );

/** Render the "book a free call" card, with the holiday offer while it runs. */
function wsp_mcp_render_call_cta() {
    $holiday = time() < strtotime( WSP_MCP_HOLIDAY_OFFER_ENDS );
    ?>
    <div class="wsp-cta<?php echo $holiday ? ' wsp-cta--holiday' : ''; ?>">
        <?php if ( $holiday ) : ?>
        <div class="wsp-cta-snow" aria-hidden="true"><span>❄</span><span>❅</span><span>❆</span><span>❄</span><span>❅</span><span>❆</span></div>
        <?php endif; ?>
        <div class="wsp-cta-text">
            <?php if ( $holiday ) : ?>
            <span class="wsp-cta-badge"><?php esc_html_e( '🎄 Christmas & New Year offer: 20% OFF', 'wsp-mcp-ai-agents-connector' ); ?></span>
            <?php endif; ?>
            <h2><?php esc_html_e( 'Looking to rank your website on AI Overview?', 'wsp-mcp-ai-agents-connector' ); ?></h2>
            <?php if ( $holiday ) : ?>
            <p><?php esc_html_e( 'New year, new rankings. Book a free call by January 5 and get 20% off your first project.', 'wsp-mcp-ai-agents-connector' ); ?></p>
            <?php else : ?>
            <p><?php esc_html_e( 'Book a free call and find out what it takes to get your site into the AI answers.', 'wsp-mcp-ai-agents-connector' ); ?></p>
            <?php endif; ?>
        </div>
        <a class="wsp-cta-btn"
            href="https://websensepro.com/meet-with-saqib/"
            target="_blank"
            rel="noopener"><?php $holiday ? esc_html_e( '🎁 Claim Free Call', 'wsp-mcp-ai-agents-connector' ) : esc_html_e( 'Book a free call', 'wsp-mcp-ai-agents-connector' ); ?></a>
    </div>
    <?php
}
