/**
 * AMK Studio: Resources (WooCommerce products in the "Resources" category).
 * Grid, the 6-step "Upload a resource" wizard and the resource editor.
 */
import { html, useState, useEffect, useRef } from '../vendor/preact/standalone.module.js';
import { get, post, del, upload } from './api.js';
import { Icon, Spinner, toast, toastError, confirmBox, TextInput, TextArea, Select, Choices, Toggle, Chips, SearchBox, Pager, useDebounced, go } from './ui.js';

const PRICE = /^£?\s*\d{1,4}(\.\d{1,2})?\s*$/;
const WHOLE = /^\d{1,4}$/;
const MB = 1024 * 1024;

const Pill = ( { tone, children } ) => html`<span class=${ 'st-pill st-pill--' + ( tone || 'grey' ) }>${ children }</span>`;

const size = ( b ) => ( b >= MB ? ( b / MB ).toFixed( 1 ) + ' MB' : Math.max( 1, Math.round( b / 1024 ) ) + ' KB' );

const priceError = ( free, price ) => {
	if ( free ) {
		return '';
	}
	if ( ! PRICE.test( String( price ) ) || parseFloat( String( price ).replace( /[£\s]/g, '' ) ) <= 0 ) {
		return 'Type the price in pounds, e.g. 4.99.';
	}
	if ( parseFloat( String( price ).replace( /[£\s]/g, '' ) ) > 999.99 ) {
		return 'The price must be £999.99 or less.';
	}
	return '';
};

const pdfError = ( file, max ) => {
	if ( ! file ) {
		return 'Choose the PDF that buyers will download.';
	}
	if ( ! /\.pdf$/i.test( file.name ) ) {
		return 'Choose a PDF file. Other types of file can\'t be sold here.';
	}
	if ( file.size > max * MB ) {
		return 'This file is too large. The maximum is ' + max + ' MB.';
	}
	return '';
};

const imageError = ( file ) => {
	if ( ! file ) {
		return '';
	}
	if ( ! /\.(jpe?g|png)$/i.test( file.name ) ) {
		return 'Choose a JPG or PNG picture.';
	}
	if ( file.size > 10 * MB ) {
		return 'This picture is too large. The maximum is 10 MB.';
	}
	return '';
};

const limitError = ( k, v ) => {
	if ( '' === String( v ).trim() ) {
		return '';
	}
	const n = parseInt( v, 10 );
	if ( 'downloadLimit' === k ) {
		return WHOLE.test( String( v ).trim() ) && n >= 1 && n <= 1000 ? '' : 'Downloads per buyer must be a whole number from 1 to 1000, or empty for no limit.';
	}
	return WHOLE.test( String( v ).trim() ) && n >= 1 && n <= 3650 ? '' : 'Days the link works must be a whole number from 1 to 3650, or empty for no end.';
};

/* A file picker that also takes a dropped file. */
const FilePick = ( { label, hint, accept, file, onPick, error, busy, icon = 'upload' } ) => html`<div class=${ 'st-field' + ( error ? ' has-error' : '' ) }>
	<label class=${ 'st-drop' + ( busy ? ' is-busy' : '' ) } onDragOver=${ ( e ) => e.preventDefault() } onDrop=${ ( e ) => {
		e.preventDefault();
		if ( e.dataTransfer.files[ 0 ] ) {
			onPick( e.dataTransfer.files[ 0 ] );
		}
	} }>
		<${ Icon } name=${ icon } size=${ 30 } />
		<strong>${ busy ? 'Uploading…' : file ? file.name : label }</strong>
		<span class="st-muted st-small">${ file ? size( file.size ) + ' · choose again to change it' : hint }</span>
		<input type="file" class="st-sr" accept=${ accept } disabled=${ busy } onChange=${ ( e ) => e.currentTarget.files[ 0 ] && onPick( e.currentTarget.files[ 0 ] ) } aria-invalid=${ error ? 'true' : null } />
		<span class="st-btn st-btn--ghost st-btn--sm" aria-hidden="true">${ file ? 'Choose another file' : 'Choose a file' }</span>
	</label>
	${ error && html`<span class="st-field__error" role="alert">${ error }</span>` }
</div>`;

/* ---------------------------------------------------------------------
 * Grid
 * ------------------------------------------------------------------- */
const Card = ( { r, onChange } ) => {
	const [ busy, setBusy ] = useState( false );
	const publish = async ( on ) => {
		setBusy( true );
		try {
			const n = await post( 'resources/' + r.id, { published: on } );
			onChange( n );
			toast( on ? '"' + r.title + '" is on the website.' : '"' + r.title + '" is hidden from the website.', { undo: async () => onChange( await post( 'resources/' + r.id, { published: ! on } ) ) } );
		} catch ( e ) {
			toastError( e );
		}
		setBusy( false );
	};
	return html`<li class="st-card st-rcard">
		<div class="st-rcard__media">
			${ r.image ? html`<img src=${ r.image } alt="" loading="lazy" />` : html`<span class="st-rcard__blank" aria-hidden="true"><${ Icon } name="file" size=${ 34 } /></span>` }
			<span class=${ 'st-rcard__tag' + ( r.free ? ' is-free' : '' ) }>${ r.free ? 'Free' : 'Premium' }</span>
		</div>
		<div class="st-rcard__body">
			<p class="st-small st-muted">${ r.categoryLabel || html`<span class="st-warn-text">Choose a category</span>` }</p>
			<h3 class="st-h3 st-rcard__title">${ r.title }</h3>
			<p class="st-rcard__facts"><strong>${ r.priceText }</strong><span class="st-muted">${ r.sales } ${ 1 === r.sales ? 'sale' : 'sales' }</span></p>
			${ ! r.hasFile && html`<p class="st-warn st-small">No PDF yet: buyers would get nothing. Add one before publishing.</p>` }
			<${ Toggle } label=${ r.published ? 'On the website' : 'Hidden (draft)' } checked=${ r.published } onChange=${ ( v ) => ! busy && publish( v ) } />
			<a class="st-btn st-btn--ghost st-btn--sm" href=${ '#/resources/' + r.id } aria-label=${ 'Edit ' + r.title }>Edit</a>
		</div>
	</li>`;
};

const Grid = () => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ cat, setCat ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const q = useDebounced( search, 300 );
	const load = () => get( 'resources?page=' + page + '&category=' + cat + '&search=' + encodeURIComponent( q ) ).then( ( d ) => {
		setData( d );
		setFailed( '' );
	} ).catch( ( e ) => setFailed( e.message ) );
	useEffect( () => {
		load();
	}, [ cat, q, page ] );
	useEffect( () => setPage( 1 ), [ cat, q ] );
	const chips = data ? [ { key: '', label: 'All' }, ...Object.entries( data.categories ).map( ( [ k, v ] ) => ( { key: k, label: v } ) ) ] : [];
	return html`<div class="st-page">
		<header class="st-pagehead">
			<div>
				<h1 class="st-serif st-h1">Resources</h1>
				<p class="st-muted">PDFs you sell or give away on the website's Resources page.</p>
			</div>
			<div class="st-pagehead__actions">
				${ data && html`<a class="st-btn st-btn--ghost" href=${ data.pageUrl } target="_blank" rel="noopener">See the Resources page <${ Icon } name="external" size=${ 16 } /></a>` }
				<a class="st-btn st-btn--gold" href="#/resources/new"><${ Icon } name="upload" size=${ 18 } /> Upload a resource</a>
			</div>
		</header>
		<div class="st-toolbar">
			<${ SearchBox } label="Search resources" value=${ search } onInput=${ setSearch } placeholder="Search by title" />
			${ data && html`<${ Chips } label="Category" chips=${ chips } value=${ cat } onPick=${ setCat } />` }
		</div>
		${ failed ? html`<section class="st-card"><p class="st-error">${ failed }</p><button type="button" class="st-btn st-btn--navy" onClick=${ load }>Try again</button></section>` : ! data ? html`<${ Spinner } />` : data.resources.length ? html`<div class="st-stack">
			<p class="st-muted st-small" aria-live="polite">${ data.total } ${ 1 === data.total ? 'resource' : 'resources' }</p>
			<ul class="st-rgrid">${ data.resources.map( ( r ) => html`<${ Card } key=${ r.id } r=${ r } onChange=${ ( n ) => setData( { ...data, resources: data.resources.map( ( x ) => ( x.id === n.id ? n : x ) ) } ) } />` ) }</ul>
			<${ Pager } page=${ page } pages=${ data.pages } onPage=${ setPage } label="Resource pages" />
		</div>` : html`<section class="st-card"><h2 class="st-h2">${ q || cat ? 'Nothing matches' : 'No resources yet' }</h2><p class="st-empty">${ q || cat ? 'Try another search or category.' : 'Upload your first PDF: a worksheet, a model answer or a revision guide. Give it away free or sell it.' }</p>${ ! q && ! cat && html`<a class="st-btn st-btn--navy" href="#/resources/new">Upload a resource</a>` }</section>` }
	</div>`;
};

/* ---------------------------------------------------------------------
 * "Upload a resource" wizard
 * ------------------------------------------------------------------- */
const STEPS = [ 'Title', 'Category', 'Price', 'PDF file', 'Cover picture', 'Publish' ];
const FIELD_STEP = { title: 1, short: 1, category: 2, free: 3, price: 3, file: 4, image: 5, published: 6 };

const Wizard = ( { cats, maxFile, onDone } ) => {
	const [ step, setStep ] = useState( 1 );
	const [ f, setF ] = useState( { title: '', short: '', category: '', free: false, price: '', published: true } );
	const [ file, setFile ] = useState( null );
	const [ image, setImage ] = useState( null );
	const [ preview, setPreview ] = useState( '' );
	const [ err, setErr ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const headRef = useRef();
	useEffect( () => headRef.current && headRef.current.focus(), [ step ] );
	useEffect( () => {
		if ( ! image ) {
			setPreview( '' );
			return undefined;
		}
		const u = URL.createObjectURL( image );
		setPreview( u );
		return () => URL.revokeObjectURL( u );
	}, [ image ] );
	const set = ( k, v ) => {
		setF( ( o ) => ( { ...o, [ k ]: v } ) );
		setErr( ( e ) => ( { ...e, [ k ]: '' } ) );
	};
	const check = ( s ) => {
		const e = {};
		if ( 1 === s ) {
			if ( ! f.title.trim() ) {
				e.title = 'Give the resource a title, e.g. "Paper 2 Model Answer Bundle".';
			} else if ( f.title.length > 120 ) {
				e.title = 'Keep the title under 120 characters.';
			}
			if ( f.short.length > 400 ) {
				e.short = 'Keep the description under 400 characters.';
			}
		}
		if ( 2 === s && ! f.category ) {
			e.category = 'Choose the category.';
		}
		if ( 3 === s && priceError( f.free, f.price ) ) {
			e.price = priceError( f.free, f.price );
		}
		if ( 4 === s && pdfError( file, maxFile ) ) {
			e.file = pdfError( file, maxFile );
		}
		if ( 5 === s && imageError( image ) ) {
			e.image = imageError( image );
		}
		setErr( e );
		return 0 === Object.keys( e ).length;
	};
	const next = () => check( step ) && setStep( step + 1 );
	const finish = async () => {
		for ( let s = 1; s <= 5; s++ ) {
			if ( ! check( s ) ) {
				setStep( s );
				return;
			}
		}
		const form = new FormData();
		form.append( 'title', f.title );
		form.append( 'short', f.short );
		form.append( 'category', f.category );
		form.append( 'free', f.free ? '1' : '0' );
		form.append( 'price', f.free ? '' : f.price );
		form.append( 'published', f.published ? '1' : '0' );
		form.append( 'file', file );
		if ( image ) {
			form.append( 'image', image );
		}
		setBusy( true );
		try {
			const r = await upload( 'resources', form );
			toast( f.published ? '"' + r.title + '" is on the website.' : '"' + r.title + '" is saved as a draft.' );
			onDone( r );
		} catch ( e ) {
			if ( e.field && FIELD_STEP[ e.field ] ) {
				setErr( { [ e.field ]: e.message } );
				setStep( FIELD_STEP[ e.field ] );
			}
			toastError( e );
			setBusy( false );
		}
	};
	const catLabel = cats[ f.category ] || '';
	return html`<div class="st-page st-wizard">
		<a class="st-back st-back--always" href="#/resources"><${ Icon } name="back" size=${ 18 } /> Resources</a>
		<header class="st-pagehead"><div><p class="st-muted">Step ${ step } of 6</p><h1 class="st-serif st-h1" tabIndex="-1" ref=${ headRef }>Upload a resource: ${ STEPS[ step - 1 ] }</h1></div></header>
		<ol class="st-wsteps" aria-label="Steps">${ STEPS.map( ( l, i ) => html`<li class=${ i + 1 === step ? 'is-on' : i + 1 < step ? 'is-done' : '' } aria-current=${ i + 1 === step ? 'step' : null }><span>${ i + 1 < step ? '✓' : i + 1 }</span>${ l }</li>` ) }</ol>
		<div class="st-card st-stack st-wizard__body">
			${ 1 === step && html`
				<${ TextInput } label="Title" value=${ f.title } onInput=${ ( v ) => set( 'title', v ) } error=${ err.title } max=${ 120 } placeholder="For example: Paper 2 Model Answer Bundle" autoFocus=${ true } />
				<${ TextArea } label="Short description" optional=${ true } value=${ f.short } onInput=${ ( v ) => set( 'short', v ) } error=${ err.short } rows=${ 3 } max=${ 400 } hint="What is inside, in a sentence or two." />` }
			${ 2 === step && html`
				<${ Choices } label="Category" name="category" value=${ f.category } onChange=${ ( v ) => set( 'category', v ) } options=${ Object.entries( cats ).map( ( [ k, v ] ) => ( { value: k, label: v, desc: /^language/.test( k ) ? 'GCSE English Language' : 'GCSE English Literature' } ) ) } />
				${ err.category && html`<p class="st-field__error" role="alert">${ err.category }</p>` }` }
			${ 3 === step && html`
				<${ Choices } label="Free or premium?" name="free" value=${ f.free ? 'free' : 'premium' } onChange=${ ( v ) => set( 'free', 'free' === v ) } options=${ [ { value: 'free', label: 'Free', desc: 'Anyone can download it (it still goes through a quick free checkout, so you get their email).' }, { value: 'premium', label: 'Premium', desc: 'People pay before they can download it.' } ] } />
				${ ! f.free && html`<${ TextInput } label="Price (£)" inputMode="decimal" value=${ f.price } onInput=${ ( v ) => set( 'price', v ) } error=${ err.price } placeholder="4.99" hint="In pounds, e.g. 4.99." />` }` }
			${ 4 === step && html`<${ FilePick } label="Choose the PDF" hint=${ 'PDF only · up to ' + maxFile + ' MB · stored safely: only buyers can download it' } accept=".pdf,application/pdf" file=${ file } onPick=${ ( x ) => {
				setFile( x );
				setErr( { file: pdfError( x, maxFile ) } );
			} } error=${ err.file } icon="file" />` }
			${ 5 === step && html`
				<${ FilePick } label="Choose a cover picture" hint="JPG or PNG · shown on the resource card · optional" accept=".jpg,.jpeg,.png,image/jpeg,image/png" file=${ image } onPick=${ ( x ) => {
					setImage( x );
					setErr( { image: imageError( x ) } );
				} } error=${ err.image } />
				${ preview && ! err.image && html`<div class="st-rcover"><img src=${ preview } alt="Cover preview" /><button type="button" class="st-btn st-btn--text-danger" onClick=${ () => setImage( null ) }>Remove picture</button></div>` }
				${ ! image && html`<p class="st-muted st-small">No picture? The card shows a plain cover. You can add one later.</p>` }` }
			${ 6 === step && html`
				<dl class="st-summary">
					<div><dt>Title</dt><dd>${ f.title }</dd></div>
					<div><dt>Category</dt><dd>${ catLabel }</dd></div>
					<div><dt>Price</dt><dd>${ f.free ? 'Free' : '£' + String( f.price ).replace( /[£\s]/g, '' ) }</dd></div>
					<div><dt>PDF</dt><dd>${ file ? file.name + ' (' + size( file.size ) + ')' : '' }</dd></div>
					<div><dt>Cover</dt><dd>${ image ? image.name : 'Plain cover' }</dd></div>
				</dl>
				<${ Choices } label="When should it go on the website?" name="published" value=${ f.published ? 'publish' : 'draft' } onChange=${ ( v ) => set( 'published', 'publish' === v ) } options=${ [ { value: 'publish', label: 'Publish now', desc: 'It appears on the Resources page straight away and can be bought or downloaded.' }, { value: 'draft', label: 'Save as a draft', desc: 'Only you can see it. Publish it later from Resources.' } ] } />` }
		</div>
		<div class="st-wizard__foot">
			${ step > 1 ? html`<button type="button" class="st-btn st-btn--ghost" onClick=${ () => setStep( step - 1 ) } disabled=${ busy }>← Back</button>` : html`<a class="st-btn st-btn--ghost" href="#/resources">Cancel</a>` }
			${ step < 6 ? html`<button type="button" class="st-btn st-btn--navy" onClick=${ next }>${ 5 === step && ! image ? 'Skip →' : 'Next →' }</button>` : html`<button type="button" class="st-btn st-btn--gold" onClick=${ finish } disabled=${ busy }>${ busy ? 'Uploading…' : f.published ? 'Publish resource' : 'Save draft' }</button>` }
		</div>
	</div>`;
};

/* ---------------------------------------------------------------------
 * Editor
 * ------------------------------------------------------------------- */
const pick = ( r ) => ( { title: r.title, short: r.short, category: r.category, free: r.free, price: r.price, cardLine: r.cardLine, downloadLimit: r.downloadLimit, downloadExpiry: r.downloadExpiry, published: r.published } );

const Editor = ( { id, cats, maxFile, onGone } ) => {
	const [ r, setR ] = useState( null );
	const [ f, setF ] = useState( null );
	const [ err, setErr ] = useState( {} );
	const [ missing, setMissing ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	useEffect( () => {
		get( 'resources/' + id ).then( ( d ) => {
			setR( d );
			setF( pick( d ) );
		} ).catch( ( e ) => setMissing( e.message ) );
	}, [ id ] );
	if ( missing ) {
		return html`<div class="st-page"><section class="st-card"><p class="st-error">${ missing }</p><a class="st-btn st-btn--navy" href="#/resources">Back to resources</a></section></div>`;
	}
	if ( ! r || ! f ) {
		return html`<${ Spinner } />`;
	}
	const set = ( k, v ) => {
		setF( ( o ) => ( { ...o, [ k ]: v } ) );
		setErr( ( e ) => ( { ...e, [ k ]: 'downloadLimit' === k || 'downloadExpiry' === k ? limitError( k, v ) : 'price' === k ? priceError( f.free, v ) : 'title' === k && ! v.trim() ? 'Give the resource a title.' : '' } ) );
	};
	const save = async ( e ) => {
		e.preventDefault();
		const e2 = {
			title: f.title.trim() ? '' : 'Give the resource a title.',
			category: f.category ? '' : 'Choose the category.',
			price: priceError( f.free, f.price ),
			downloadLimit: limitError( 'downloadLimit', f.downloadLimit ),
			downloadExpiry: limitError( 'downloadExpiry', f.downloadExpiry ),
		};
		if ( Object.values( e2 ).some( Boolean ) ) {
			setErr( e2 );
			toast( 'Not saved yet: check the highlighted fields.', { tone: 'error' } );
			return;
		}
		setBusy( 'save' );
		const before = pick( r );
		try {
			const n = await post( 'resources/' + id, f );
			setR( n );
			setF( pick( n ) );
			toast( 'Resource saved.', { undo: async () => {
				const b = await post( 'resources/' + id, before );
				setR( b );
				setF( pick( b ) );
			} } );
		} catch ( er ) {
			if ( er.field ) {
				setErr( { [ er.field ]: er.message } );
			}
			toastError( er );
		}
		setBusy( '' );
	};
	const send = async ( kind, file ) => {
		const bad = 'file' === kind ? pdfError( file, maxFile ) : imageError( file );
		if ( bad ) {
			setErr( { [ kind ]: bad } );
			toast( bad, { tone: 'error' } );
			return;
		}
		if ( 'file' === kind && r.sales > 0 && ! await confirmBox( { title: 'Replace the PDF?', text: 'The ' + r.sales + ' people who already bought "' + r.title + '" will get the new file from their download link. The old file is removed.', yes: 'Replace the PDF' } ) ) {
			return;
		}
		const form = new FormData();
		form.append( kind, file );
		setBusy( kind );
		try {
			const n = await upload( 'resources/' + id + '/' + kind, form );
			setR( n );
			setErr( {} );
			toast( 'file' === kind ? 'New PDF uploaded.' : 'New cover picture saved.' );
		} catch ( er ) {
			if ( er.field ) {
				setErr( { [ er.field ]: er.message } );
			}
			toastError( er );
		}
		setBusy( '' );
	};
	const remove = async () => {
		const yes = await confirmBox( { title: 'Delete "' + r.title + '"?', text: 'It disappears from the website. People who already bought it can still download it from their account. You can undo this for 10 seconds.', yes: 'Delete resource', danger: true } );
		if ( ! yes ) {
			return;
		}
		try {
			await del( 'resources/' + id );
			onGone();
			go( 'resources' );
			toast( '"' + r.title + '" deleted.', { undo: async () => {
				await post( 'resources/' + id + '/restore' );
				onGone();
				go( 'resources/' + id );
			} } );
		} catch ( er ) {
			toastError( er );
		}
	};
	return html`<div class="st-page st-reditor">
		<a class="st-back st-back--always" href="#/resources"><${ Icon } name="back" size=${ 18 } /> Resources</a>
		<header class="st-pagehead"><div>
			<h1 class="st-serif st-h1">${ r.title }</h1>
			<p class="st-muted">${ r.sales } ${ 1 === r.sales ? 'sale' : 'sales' } · ${ r.published ? 'On the website' : 'Hidden (draft)' }</p>
		</div></header>
		${ r.sample && html`<p class="st-warn">This is a sample resource made by the setup. Change the title and description, and upload your own PDF.</p>` }
		<div class="st-reditor__cols">
			<form class="st-card st-stack" onSubmit=${ save } novalidate>
				<h2 class="st-h2">Details</h2>
				<${ TextInput } label="Title" value=${ f.title } onInput=${ ( v ) => set( 'title', v ) } error=${ err.title } max=${ 120 } />
				<${ TextArea } label="Short description" optional=${ true } value=${ f.short } onInput=${ ( v ) => set( 'short', v ) } error=${ err.short } rows=${ 3 } max=${ 400 } />
				<${ Select } label="Category" value=${ f.category } onChange=${ ( v ) => set( 'category', v ) } error=${ err.category } options=${ { '': 'Choose a category', ...cats } } />
				<${ Choices } label="Free or premium?" name="free" value=${ f.free ? 'free' : 'premium' } onChange=${ ( v ) => set( 'free', 'free' === v ) } options=${ [ { value: 'free', label: 'Free' }, { value: 'premium', label: 'Premium (paid)' } ] } />
				${ ! f.free && html`<${ TextInput } label="Price (£)" inputMode="decimal" value=${ f.price } onInput=${ ( v ) => set( 'price', v ) } error=${ err.price } placeholder="4.99" />` }
				<${ TextInput } label="Line above the title on the card" optional=${ true } value=${ f.cardLine } onInput=${ ( v ) => set( 'cardLine', v ) } error=${ err.cardLine } max=${ 60 } hint=${ 'Empty = "PDF · ' + ( cats[ f.category ] || 'category' ) + '".' } />
				<fieldset class="st-rules">
					<legend class="st-h3">Download limits</legend>
					<${ TextInput } label="Downloads per buyer" optional=${ true } value=${ f.downloadLimit } onInput=${ ( v ) => set( 'downloadLimit', v ) } error=${ err.downloadLimit } hint="Empty = as many times as they like." />
					<${ TextInput } label="Days the download link works" optional=${ true } value=${ f.downloadExpiry } onInput=${ ( v ) => set( 'downloadExpiry', v ) } error=${ err.downloadExpiry } hint="Counted from the day they buy. Empty = it never ends." />
				</fieldset>
				<${ Toggle } label="Published (on the website)" checked=${ f.published } onChange=${ ( v ) => set( 'published', v ) } hint=${ ! r.hasFile ? 'Upload the PDF first.' : '' } />
				${ err.published && html`<p class="st-field__error" role="alert">${ err.published }</p>` }
				<div class="st-formfoot">
					<button type="button" class="st-btn st-btn--text-danger" onClick=${ remove }><${ Icon } name="trash" size=${ 16 } /> Delete resource</button>
					<span class="st-grow"></span>
					<button type="submit" class="st-btn st-btn--navy" disabled=${ !! busy }>${ 'save' === busy ? 'Saving…' : 'Save changes' }</button>
				</div>
			</form>
			<div class="st-stack">
				<section class="st-card st-stack" aria-label="PDF file">
					<h2 class="st-h2">PDF file</h2>
					${ r.hasFile ? html`<p><${ Icon } name="file" size=${ 18 } /> <strong>${ r.fileName }</strong></p>` : html`<p class="st-warn">No PDF yet. Upload one so buyers get a file.</p>` }
					<${ FilePick } label=${ r.hasFile ? 'Replace the PDF' : 'Upload the PDF' } hint=${ 'PDF only · up to ' + maxFile + ' MB' } accept=".pdf,application/pdf" file=${ null } onPick=${ ( x ) => send( 'file', x ) } error=${ err.file } busy=${ 'file' === busy } icon="file" />
				</section>
				<section class="st-card st-stack" aria-label="Cover picture">
					<h2 class="st-h2">Cover picture</h2>
					${ r.image ? html`<div class="st-rcover"><img src=${ r.image } alt=${ 'Cover of ' + r.title } loading="lazy" /></div>` : html`<p class="st-muted st-small">No picture yet: the card shows a plain cover.</p>` }
					<${ FilePick } label=${ r.image ? 'Replace the picture' : 'Add a picture' } hint="JPG or PNG · up to 10 MB" accept=".jpg,.jpeg,.png,image/jpeg,image/png" file=${ null } onPick=${ ( x ) => send( 'image', x ) } error=${ err.image } busy=${ 'image' === busy } />
				</section>
			</div>
		</div>
	</div>`;
};

/* ---------------------------------------------------------------------
 * The screen
 * ------------------------------------------------------------------- */
export const Resources = ( { parts } ) => {
	const [ meta, setMeta ] = useState( null );
	const [ tick, setTick ] = useState( 0 );
	useEffect( () => {
		get( 'resources?page=1' ).then( ( d ) => setMeta( { cats: d.categories, maxFile: d.maxFile } ) ).catch( toastError );
	}, [] );
	if ( 'new' === parts[ 0 ] ) {
		return meta ? html`<${ Wizard } cats=${ meta.cats } maxFile=${ meta.maxFile } onDone=${ ( r ) => go( 'resources/' + r.id ) } />` : html`<${ Spinner } />`;
	}
	if ( parts[ 0 ] && /^\d+$/.test( parts[ 0 ] ) ) {
		return meta ? html`<${ Editor } key=${ parts[ 0 ] + '-' + tick } id=${ parts[ 0 ] } cats=${ meta.cats } maxFile=${ meta.maxFile } onGone=${ () => setTick( tick + 1 ) } />` : html`<${ Spinner } />`;
	}
	return html`<${ Grid } key=${ tick } />`;
};
