/* Eatzino blocks – plain JS (no build step). Rendered on the server by the
 * shortcodes; "Menu list" and "Opening hours" show the real content in the
 * editor (ServerSideRender). */
(function (wp) {
  var el = wp.element.createElement;
  var __ = wp.i18n.__;
  var registerBlockType = wp.blocks.registerBlockType;
  var InspectorControls = wp.blockEditor.InspectorControls;
  var useBlockProps = wp.blockEditor.useBlockProps;
  var PanelBody = wp.components.PanelBody;
  var TextControl = wp.components.TextControl;
  var RangeControl = wp.components.RangeControl;
  var ToggleControl = wp.components.ToggleControl;
  var SelectControl = wp.components.SelectControl;
  var ServerSideRender = wp.serverSideRender;
  var config = window.EatzinoBlocksConfig || {};
  var defaultLabel = config.label || "Order online";
  var color = config.color || "#006FDE";
  var DOMAIN = "eatzino-online-ordering";

  function notConnected() {
    return el(
      "p",
      { style: { padding: "12px", border: "1px dashed #c3c4c7", borderRadius: "6px" } },
      __("Connect your restaurant first: Eatzino → Settings.", DOMAIN)
    );
  }

  function placeholder(text) {
    return el(
      "div",
      {
        style: {
          border: "2px dashed " + color,
          borderRadius: "12px",
          padding: "32px 16px",
          textAlign: "center",
        },
      },
      text
    );
  }

  registerBlockType("eatzino/order-button", {
    apiVersion: 2,
    title: __("Eatzino Order Button", DOMAIN),
    description: __("A button that opens ordering in an overlay.", DOMAIN),
    icon: "cart",
    category: "widgets",
    keywords: ["order", "bestellen", "eatzino", "food"],
    attributes: {
      label: { type: "string", default: "" },
      style: { type: "string", default: "filled" },
    },
    edit: function (props) {
      var outline = props.attributes.style === "outline";
      return el(
        "div",
        useBlockProps(),
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __("Button", DOMAIN) },
            el(TextControl, {
              label: __("Button text", DOMAIN),
              help: __("Leave empty to use the text from the plugin settings.", DOMAIN),
              value: props.attributes.label,
              onChange: function (value) {
                props.setAttributes({ label: value });
              },
            }),
            el(SelectControl, {
              label: __("Style", DOMAIN),
              value: props.attributes.style,
              options: [
                { label: __("Filled", DOMAIN), value: "filled" },
                { label: __("Outline", DOMAIN), value: "outline" },
              ],
              onChange: function (value) {
                props.setAttributes({ style: value });
              },
            })
          )
        ),
        config.connected
          ? el(
              "span",
              {
                style: {
                  display: "inline-block",
                  background: outline ? "transparent" : color,
                  color: outline ? color : "#fff",
                  boxShadow: outline ? "inset 0 0 0 2px " + color : "none",
                  borderRadius: "999px",
                  padding: "14px 26px",
                  fontWeight: 600,
                  lineHeight: 1,
                },
              },
              props.attributes.label || defaultLabel
            )
          : notConnected()
      );
    },
    save: function () {
      return null;
    },
  });

  registerBlockType("eatzino/menu-list", {
    apiVersion: 2,
    title: __("Eatzino Menu (page content)", DOMAIN),
    description: __(
      "Your dishes, photos and prices as part of the page – readable for Google. “+” opens ordering.",
      DOMAIN
    ),
    icon: "list-view",
    category: "widgets",
    keywords: ["menu", "speisekarte", "eatzino", "dishes"],
    attributes: {
      photos: { type: "boolean", default: true },
      category: { type: "string", default: "" },
      allergens: { type: "boolean", default: true },
    },
    edit: function (props) {
      return el(
        "div",
        useBlockProps(),
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __("Menu", DOMAIN) },
            el(ToggleControl, {
              label: __("Show dish photos", DOMAIN),
              checked: props.attributes.photos,
              onChange: function (value) {
                props.setAttributes({ photos: value });
              },
            }),
            el(ToggleControl, {
              label: __("Show allergens and diet tags", DOMAIN),
              checked: props.attributes.allergens,
              onChange: function (value) {
                props.setAttributes({ allergens: value });
              },
            }),
            el(TextControl, {
              label: __("Only this category (optional)", DOMAIN),
              help: __("e.g. Pizza – leave empty for the whole menu.", DOMAIN),
              value: props.attributes.category,
              onChange: function (value) {
                props.setAttributes({ category: value });
              },
            })
          )
        ),
        config.connected
          ? el(ServerSideRender, { block: "eatzino/menu-list", attributes: props.attributes })
          : notConnected()
      );
    },
    save: function () {
      return null;
    },
  });

  registerBlockType("eatzino/reservation", {
    apiVersion: 2,
    title: __("Eatzino Table Booking", DOMAIN),
    description: __("Guests book a table – party size, day and time, no account needed.", DOMAIN),
    icon: "calendar-alt",
    category: "widgets",
    keywords: ["reservation", "booking", "table", "reservierung", "tisch", "eatzino"],
    attributes: {
      mode: { type: "string", default: "form" },
      label: { type: "string", default: "" },
    },
    edit: function (props) {
      var isButton = props.attributes.mode === "button";
      return el(
        "div",
        useBlockProps(),
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __("Table booking", DOMAIN) },
            el(SelectControl, {
              label: __("Show", DOMAIN),
              value: props.attributes.mode,
              options: [
                { label: __("Booking form in the page", DOMAIN), value: "form" },
                { label: __("Button that opens booking", DOMAIN), value: "button" },
              ],
              onChange: function (value) {
                props.setAttributes({ mode: value });
              },
            }),
            isButton &&
              el(TextControl, {
                label: __("Button text", DOMAIN),
                value: props.attributes.label,
                placeholder: __("Book a table", DOMAIN),
                onChange: function (value) {
                  props.setAttributes({ label: value });
                },
              })
          )
        ),
        !config.connected
          ? notConnected()
          : isButton
            ? el(
                "span",
                {
                  style: {
                    display: "inline-block",
                    background: color,
                    color: "#fff",
                    borderRadius: "999px",
                    padding: "14px 26px",
                    fontWeight: 600,
                    lineHeight: 1,
                  },
                },
                props.attributes.label || __("Book a table", DOMAIN)
              )
            : placeholder(__("Table booking form – guests choose party size, day and time.", DOMAIN))
      );
    },
    save: function () {
      return null;
    },
  });

  registerBlockType("eatzino/hours", {
    apiVersion: 2,
    title: __("Eatzino Opening Hours", DOMAIN),
    description: __("Opening hours with “Open now” in your restaurant’s time.", DOMAIN),
    icon: "clock",
    category: "widgets",
    keywords: ["hours", "öffnungszeiten", "eatzino"],
    attributes: { status: { type: "boolean", default: true } },
    edit: function (props) {
      return el(
        "div",
        useBlockProps(),
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __("Opening hours", DOMAIN) },
            el(ToggleControl, {
              label: __("Show “Open now” line", DOMAIN),
              checked: props.attributes.status,
              onChange: function (value) {
                props.setAttributes({ status: value });
              },
            })
          )
        ),
        config.connected
          ? el(ServerSideRender, { block: "eatzino/hours", attributes: props.attributes })
          : notConnected()
      );
    },
    save: function () {
      return null;
    },
  });

  registerBlockType("eatzino/menu", {
    apiVersion: 2,
    title: __("Eatzino Ordering Widget", DOMAIN),
    description: __("The complete ordering widget (menu + cart) inside the page.", DOMAIN),
    icon: "food",
    category: "widgets",
    keywords: ["order", "widget", "eatzino"],
    attributes: { height: { type: "number", default: 800 } },
    edit: function (props) {
      return el(
        "div",
        useBlockProps(),
        el(
          InspectorControls,
          null,
          el(
            PanelBody,
            { title: __("Widget", DOMAIN) },
            el(RangeControl, {
              label: __("Height (px)", DOMAIN),
              min: 300,
              max: 3000,
              step: 50,
              value: props.attributes.height,
              onChange: function (value) {
                props.setAttributes({ height: value || 800 });
              },
            })
          )
        ),
        config.connected
          ? placeholder(
              __("Eatzino ordering widget – shown here on the published page.", DOMAIN) +
                " (" +
                props.attributes.height +
                " px)"
            )
          : notConnected()
      );
    },
    save: function () {
      return null;
    },
  });
})(window.wp);
