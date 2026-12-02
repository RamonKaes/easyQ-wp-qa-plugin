/**
 * Fails when a change adds lines of PHP that no test runs (F-2).
 *
 * Usage: node tests/coverage/diff-coverage.js BASE COVERAGE.json...
 *
 * Reads the lines that `git diff BASE` adds to `easyq.php`, `uninstall.php` and `includes/`,
 * and the coverage that `prepend.php` wrote for each test run (unit, single site, multisite).
 * An added line fails if Xdebug calls it executable and no run executed it, or if no run
 * loaded its file at all. A line goes unchecked if a comment `// Not covered: <why>` or
 * `// Not reachable: <why>` stands above it in its block, the way the code already marks such
 * lines (a branch only a race reaches, a redirect followed by exit, a check kept as a second net).
 *
 * The whole total is reported, not checked: most of the lines no test runs are older than
 * this check, and a gate on the total would need thousands of exceptions.
 */
const { execFileSync } = require( 'child_process' );
const { readFileSync } = require( 'fs' );

const [ base, ...reports ] = process.argv.slice( 2 );
if ( ! base || reports.length === 0 ) {
	process.stderr.write(
		'Usage: node tests/coverage/diff-coverage.js BASE COVERAGE.json...\n'
	);
	process.exit( 2 );
}

// Per file: the executable lines, and those a run executed.
const executable = new Map();
const executed = new Map();
for ( const report of reports ) {
	for ( const [ file, lines ] of Object.entries(
		JSON.parse( readFileSync( report, 'utf8' ) )
	) ) {
		for ( const [ line, hits ] of Object.entries( lines ) ) {
			if ( hits === -2 ) {
				continue;
			}
			const into = hits === 1 ? executed : executable;
			if ( ! into.has( file ) ) {
				into.set( file, new Set() );
			}
			into.get( file ).add( Number( line ) );
		}
	}
}
for ( const [ file, lines ] of executed ) {
	if ( ! executable.has( file ) ) {
		executable.set( file, new Set() );
	}
	lines.forEach( ( line ) => executable.get( file ).add( line ) );
}

/**
 * Lines a diff adds, by file.
 *
 * @return {Map<string, number[]>} Added line numbers in the new version of each file.
 */
function addedLines() {
	const diff = execFileSync(
		'git',
		[
			'diff',
			'--unified=0',
			'--no-color',
			'--diff-filter=AMR',
			base,
			'--',
			'easyq.php',
			'uninstall.php',
			'includes/*.php',
		],
		{ encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 }
	);
	const added = new Map();
	let file = null;
	for ( const line of diff.split( '\n' ) ) {
		const name = line.match( /^\+\+\+ b\/(.+)$/ );
		if ( name ) {
			file = name[ 1 ];
			added.set( file, [] );
			continue;
		}
		const hunk = line.match( /^@@ -\S+ \+(\d+)(?:,(\d+))? @@/ );
		if ( hunk && file ) {
			const start = Number( hunk[ 1 ] );
			const count = hunk[ 2 ] === undefined ? 1 : Number( hunk[ 2 ] );
			for ( let n = start; n < start + count; n++ ) {
				added.get( file ).push( n );
			}
		}
	}
	return added;
}

/**
 * Indentation of a line, in characters.
 *
 * @param {string} text Line.
 * @return {number} Number of leading whitespace characters.
 */
const indent = ( text ) => text.match( /^\s*/ )[ 0 ].length;

/**
 * Whether a comment `// Not covered:` or `// Not reachable` marks a line: it stands above the line, or above a
 * statement that opens the line's block, with no blank line in between.
 *
 * @param {string[]} source Lines of the file.
 * @param {number}   number Line number, from 1.
 * @return {boolean} Whether the line is marked.
 */
function marked( source, number ) {
	for (
		let n = number - 2, depth = indent( source[ number - 1 ] );
		n >= 0;
		n--
	) {
		const text = source[ n ];
		if ( text.trim() === '' ) {
			return false;
		}
		if ( indent( text ) > depth ) {
			continue;
		}
		if ( /^\s*\/\/ Not (covered|reachable)\b/.test( text ) ) {
			return true;
		}
		depth = indent( text );
	}
	return false;
}

const failures = [];
for ( const [ file, lines ] of addedLines() ) {
	if ( lines.length === 0 ) {
		continue;
	}
	const source = readFileSync( file, 'utf8' ).split( '\n' );
	if ( ! executable.has( file ) ) {
		failures.push( `${ file }: no test loads this file` );
		continue;
	}
	for ( const number of lines ) {
		if (
			executable.get( file ).has( number ) &&
			! executed.get( file )?.has( number ) &&
			! marked( source, number )
		) {
			failures.push(
				`${ file }:${ number }: ${ source[ number - 1 ].trim() }`
			);
		}
	}
}

let total = 0;
let run = 0;
for ( const [ file, lines ] of executable ) {
	if ( file.startsWith( 'includes/' ) ) {
		total += lines.size;
		run += executed.get( file )?.size ?? 0;
	}
}
process.stdout.write(
	`Executable lines under includes/ that the tests run: ${ run } of ${ total }.\n`
);

if ( failures.length > 0 ) {
	process.stdout.write(
		`Lines added since ${ base } that no test runs (cover them with a test, or mark them with "// Not covered: <why>" or "// Not reachable: <why>"):\n${ failures
			.map( ( failure ) => `  ${ failure }` )
			.join( '\n' ) }\n`
	);
	process.exit( 1 );
}
process.stdout.write( `Every executable line added since ${ base } runs.\n` );
