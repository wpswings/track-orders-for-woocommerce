const { registerBlockType } = wp.blocks;
const { __ } = wp.i18n;
const { TextControl, PanelBody } = wp.components;
const { useBlockProps } = wp.blockEditor;

registerBlockType('wpswings/tofw-embed-block', {
    title: __( 'WPSwings Tracking Info', 'track-orders-for-woocommerce' ),
    icon: 'location-alt',
    category: 'widgets',
    // Replaced by the "Track Order" block: hidden from the inserter, existing blocks keep working
    // (rendered on the server, so the saved shortcode text is never shown to visitors).
    supports: { inserter: false },
    attributes: {
        id: { type: 'string', default: 'Order ID' },
        alig: { type: 'string', default: 'right' },
    },
    edit: function (props) {
        return wp.element.createElement('div', useBlockProps(),
            wp.element.createElement(TextControl, {
                label: __( 'Order ID', 'track-orders-for-woocommerce' ),
                value: props.attributes.id,
                onChange: function (id) { props.setAttributes({ id: id }) },
                placeholder: __( 'Enter Order ID', 'track-orders-for-woocommerce' )
            }),
            wp.element.createElement(TextControl, {
                label: __( 'Alignment', 'track-orders-for-woocommerce' ),
                value: props.attributes.alig,
                onChange: function (alig) { props.setAttributes({ alig: alig }) },
                placeholder: __( 'Enter Alignment (e.g., right)', 'track-orders-for-woocommerce' )
            }),
            wp.element.createElement('p', {}, __( 'This block is deprecated. Please use the Track Order block instead.', 'track-orders-for-woocommerce' ))
        );
    },
    save: function (props) {
        return wp.element.createElement('div', useBlockProps.save(), `[wps_tracking_info order_id="${props.attributes.id}" align="${props.attributes.alig}"]`);
    },
    deprecated: [
        {
            attributes: {
                id: { type: 'string', default: 'Order ID' },
                alig: { type: 'string', default: 'right' },
            },
            // Markup saved without block wrapper props (no generated class name).
            save: function (props) {
                return wp.element.createElement('div', {}, `[wps_tracking_info order_id="${props.attributes.id}" align="${props.attributes.alig}"]`);
            }
        }
    ]
});