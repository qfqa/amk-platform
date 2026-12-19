/**
 * AMK Studio: talking to the server (REST namespace amk/v1).
 * Every request sends the wp_rest nonce; errors come back as plain-English messages.
 */
const boot = window.AMK_STUDIO || {};

export class ApiError extends Error {
	constructor( message, status, field ) {
		super( message );
		this.status = status;
		this.field = field || '';
	}
}

const friendly = ( status ) => {
	if ( 0 === status ) {
		return 'The website could not be reached. Check your internet connection and try again.';
	}
	if ( 401 === status ) {
		return 'You have been logged out. Please log in again.';
	}
	if ( 403 === status ) {
		return 'Sorry, your account is not allowed to do that.';
	}
	if ( 404 === status ) {
		return 'That could not be found. It may have been deleted.';
	}
	if ( 429 === status ) {
		return 'That was a lot of changes in a short time. Please wait a minute and try again.';
	}
	return 'Something went wrong. Please try again.';
};

export async function api( path, opts = {} ) {
	const init = {
		method: opts.method || 'GET',
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': boot.nonce, Accept: 'application/json' },
	};
	if ( opts.form ) {
		init.body = opts.form;
	} else if ( undefined !== opts.body ) {
		init.headers[ 'Content-Type' ] = 'application/json';
		init.body = JSON.stringify( opts.body );
	}
	let res;
	try {
		res = await fetch( boot.rest + path.replace( /^\//, '' ), init );
	} catch ( e ) {
		throw new ApiError( friendly( 0 ), 0 );
	}
	let data = null;
	try {
		data = await res.json();
	} catch ( e ) {
		data = null;
	}
	if ( ! res.ok ) {
		const msg = data && data.message && 'string' === typeof data.message && ! /^rest_/.test( data.code || '' ) ? data.message : friendly( res.status );
		throw new ApiError( msg, res.status, data && data.data && data.data.field );
	}
	return data;
}

export const get = ( p ) => api( p );
export const post = ( p, body ) => api( p, { method: 'POST', body: body || {} } );
export const del = ( p ) => api( p, { method: 'DELETE' } );
export const upload = ( p, form ) => api( p, { method: 'POST', form } );
export { boot };
