const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		editor: path.resolve( __dirname, 'assets/src/editor/index.js' ),
		classic: path.resolve( __dirname, 'assets/src/classic/index.js' ),
		studio: path.resolve( __dirname, 'assets/src/studio/index.js' ),
		settings: path.resolve( __dirname, 'assets/src/settings/index.js' ),
		styles: path.resolve( __dirname, 'assets/src/styles/index.jsx' ),
		admin: path.resolve( __dirname, 'assets/src/admin/index.js' ),
		setup: path.resolve( __dirname, 'assets/src/setup/index.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
	},
};
