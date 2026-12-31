const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

const plugins = ( defaultConfig.plugins || [] ).filter(
	( plugin ) =>
		plugin?.constructor?.name !== 'DependencyExtractionWebpackPlugin'
);

module.exports = {
	...defaultConfig,
	entry: {
		pos: path.resolve( __dirname, 'src/app/pos/index.js' ),
		kds: path.resolve( __dirname, 'src/app/kds/index.js' ),
		admin: path.resolve( __dirname, 'src/app/admin/index.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
	},
	plugins,
};
