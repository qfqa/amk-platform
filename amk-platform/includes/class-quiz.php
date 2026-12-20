<?php
/**
 * Lesson quizzes: up to 10 multiple-choice questions per lesson, marked on the server.
 *
 * The quiz is kept on the lesson (post meta _amk_quiz); every attempt is a row in
 * {prefix}amk_quiz. The correct answers never reach the page before an attempt, and
 * after a failed attempt they are only shown once no tries are left. With "must pass
 * to complete" on, AMK_Watch::can_complete() also waits for a pass, next to the
 * watch-time rule.
 *
 * @package AMK_Platform
 */

defined( 'ABSPATH' ) || exit;

/**
 * Quizzes.
 */
class AMK_Quiz {

	const META     = '_amk_quiz';
	const TABLE    = 'amk_quiz';
	const MAX_Q    = 10;
	const MIN_A    = 2;
	const MAX_A    = 4;
	const MAX_TRY  = 20;
	const RATE_MAX = 30;

	/**
	 * Per-request cache of attempts.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_amk_quiz', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_amk_quiz', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_nopriv_amk_quiz', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_amk_quiz', array( __CLASS__, 'handle' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'cleanup_post' ) );
		add_action( 'delete_user', array( __CLASS__, 'cleanup_user' ) );
	}

	/* ---------------------------------------------------------------------
	 * The quiz on a lesson
	 * ------------------------------------------------------------------- */

	/**
	 * An empty quiz.
	 *
	 * @return array
	 */
	public static function blank() {
		return array(
			'questions' => array(),
			'pass'      => '',
			'tries'     => 0,
			'must_pass' => false,
		);
	}

	/**
	 * The quiz of a lesson (always well-formed).
	 *
	 * @param int $lesson Lesson.
	 * @return array questions[ q, answers[], correct, explain ], pass ('' = site default), tries (0 = no limit), must_pass
	 */
	public static function get( $lesson ) {
		$raw = get_post_meta( (int) $lesson, self::META, true );
		if ( ! is_array( $raw ) ) {
			return self::blank();
		}
		$clean = self::sanitize( $raw, false );
		return is_wp_error( $clean ) ? self::blank() : $clean;
	}

	/**
	 * Does the lesson have a quiz?
	 *
	 * @param int $lesson Lesson.
	 * @return bool
	 */
	public static function has( $lesson ) {
		$q = self::get( $lesson );
		return count( $q['questions'] ) > 0;
	}

	/**
	 * Site-wide pass mark (AMK Settings → Learning), 70% by default.
	 *
	 * @return int
	 */
	public static function site_pass() {
		$p = (int) amk_setting( 'quiz_pass_pct', 70 );
		return $p >= 1 && $p <= 100 ? $p : 70;
	}

	/**
	 * Pass mark of a lesson's quiz.
	 *
	 * @param int        $lesson Lesson.
	 * @param array|null $quiz   Quiz.
	 * @return int
	 */
	public static function pass_mark( $lesson, $quiz = null ) {
		$quiz = $quiz ? $quiz : self::get( $lesson );
		return '' !== (string) $quiz['pass'] ? (int) $quiz['pass'] : self::site_pass();
	}

	/**
	 * Must the student pass the quiz to complete the lesson?
	 *
	 * @param int $lesson Lesson.
	 * @return bool
	 */
	public static function must_pass( $lesson ) {
		$q = self::get( $lesson );
		return $q['must_pass'] && count( $q['questions'] ) > 0;
	}

	/**
	 * Check and tidy a quiz.
	 *
	 * @param array $raw    Quiz as sent.
	 * @param bool  $strict Return an error for problems (Studio); otherwise drop what is broken.
	 * @return array|WP_Error Error data: field "quiz", question (1-based) and the problem.
	 */
	public static function sanitize( $raw, $strict = true ) {
		$out = self::blank();
		if ( ! is_array( $raw ) ) {
			return $strict ? self::problem( 0, __( 'The quiz could not be read. Please try again.', 'amk-platform' ) ) : $out;
		}
		$qs = isset( $raw['questions'] ) && is_array( $raw['questions'] ) ? array_values( $raw['questions'] ) : array();
		if ( count( $qs ) > self::MAX_Q ) {
			if ( $strict ) {
				/* translators: %d number of questions */
				return self::problem( 0, sprintf( __( 'A quiz can have up to %d questions.', 'amk-platform' ), self::MAX_Q ) );
			}
			$qs = array_slice( $qs, 0, self::MAX_Q );
		}
		foreach ( $qs as $i => $q ) {
			$n       = $i + 1;
			$q       = is_array( $q ) ? $q : array();
			$text    = isset( $q['q'] ) ? trim( sanitize_textarea_field( (string) $q['q'] ) ) : '';
			$answers = array();
			$given   = isset( $q['answers'] ) && is_array( $q['answers'] ) ? array_values( $q['answers'] ) : array();
			foreach ( $given as $a ) {
				$answers[] = trim( sanitize_text_field( (string) $a ) );
			}
			$correct = isset( $q['correct'] ) && is_numeric( $q['correct'] ) ? (int) $q['correct'] : -1;
			$explain = isset( $q['explain'] ) ? trim( sanitize_textarea_field( (string) $q['explain'] ) ) : '';
			// Empty answer boxes at the end are ignored (unless the correct answer points at one).
			while ( $answers && '' === end( $answers ) && count( $answers ) - 1 !== $correct ) {
				array_pop( $answers );
			}
			$problem = '';
			if ( '' === $text ) {
				$problem = __( 'type the question.', 'amk-platform' );
			} elseif ( mb_strlen( $text ) > 500 ) {
				$problem = __( 'keep the question under 500 characters.', 'amk-platform' );
			} elseif ( count( $answers ) < self::MIN_A ) {
				$problem = __( 'add at least two answers.', 'amk-platform' );
			} elseif ( count( $answers ) > self::MAX_A ) {
				$problem = __( 'a question can have up to four answers.', 'amk-platform' );
			} elseif ( in_array( '', $answers, true ) ) {
				$problem = __( 'fill in every answer, or remove the empty one.', 'amk-platform' );
			} elseif ( max( array_map( 'mb_strlen', $answers ) ) > 200 ) {
				$problem = __( 'keep each answer under 200 characters.', 'amk-platform' );
			} elseif ( count( array_unique( array_map( 'mb_strtolower', $answers ) ) ) !== count( $answers ) ) {
				$problem = __( 'two answers are the same.', 'amk-platform' );
			} elseif ( $correct < 0 || $correct >= count( $answers ) ) {
				$problem = __( 'choose the correct answer.', 'amk-platform' );
			} elseif ( mb_strlen( $explain ) > 1000 ) {
				$problem = __( 'keep the explanation under 1,000 characters.', 'amk-platform' );
			}
			if ( $problem ) {
				if ( $strict ) {
					/* translators: 1 question number 2 what to fix */
					return self::problem( $n, sprintf( __( 'Question %1$d: %2$s', 'amk-platform' ), $n, $problem ) );
				}
				continue;
			}
			$out['questions'][] = array(
				'q'       => $text,
				'answers' => $answers,
				'correct' => $correct,
				'explain' => $explain,
			);
		}
		$pass = isset( $raw['pass'] ) ? trim( (string) $raw['pass'] ) : '';
		if ( '' !== $pass ) {
			if ( ! preg_match( '/^\d{1,3}$/', $pass ) || (int) $pass < 1 || (int) $pass > 100 ) {
				if ( $strict ) {
					return self::problem( 0, __( 'The pass mark is a whole number from 1 to 100, or leave it empty to use AMK Settings.', 'amk-platform' ), 'quiz.pass' );
				}
				$pass = '';
			}
		}
		$out['pass'] = '' === $pass ? '' : (int) $pass;
		$tries       = isset( $raw['tries'] ) ? trim( (string) $raw['tries'] ) : '0';
		if ( '' === $tries ) {
			$tries = '0';
		}
		if ( ! preg_match( '/^\d{1,2}$/', $tries ) || (int) $tries > self::MAX_TRY ) {
			if ( $strict ) {
				/* translators: %d most tries */
				return self::problem( 0, sprintf( __( 'Tries: use a whole number from 1 to %d, or 0 for no limit.', 'amk-platform' ), self::MAX_TRY ), 'quiz.tries' );
			}
			$tries = '0';
		}
		$out['tries']     = (int) $tries;
		$out['must_pass'] = ! empty( $raw['must_pass'] ) && 'false' !== $raw['must_pass'];
		if ( $out['must_pass'] && ! $out['questions'] && $strict ) {
			return self::problem( 0, __( 'Add at least one question before you switch on "Must pass to complete".', 'amk-platform' ), 'quiz.must_pass' );
		}
		return $out;
	}

	/**
	 * A quiz problem for Studio.
	 *
	 * @param int    $question Question number (0 = the quiz settings).
	 * @param string $message  Message.
	 * @param string $field    Field.
	 * @return WP_Error
	 */
	private static function problem( $question, $message, $field = 'quiz' ) {
		return new WP_Error(
			'amk_invalid',
			$message,
			array(
				'status'   => 422,
				'field'    => $field,
				'question' => (int) $question,
			)
		);
	}

	/**
	 * Save the quiz of a lesson.
	 *
	 * @param int   $lesson Lesson.
	 * @param array $quiz   Sanitised quiz.
	 */
	public static function save( $lesson, $quiz ) {
		if ( ! $quiz['questions'] && ! $quiz['must_pass'] && '' === (string) $quiz['pass'] && ! $quiz['tries'] ) {
			delete_post_meta( (int) $lesson, self::META );
			return;
		}
		update_post_meta( (int) $lesson, self::META, $quiz );
	}

	/* ---------------------------------------------------------------------
	 * Attempts
	 * ------------------------------------------------------------------- */

	/**
	 * Attempts of a student on a lesson, newest first.
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @return array[]
	 */
	public static function attempts( $uid, $lesson ) {
		$key = (int) $uid . ':' . (int) $lesson;
		if ( ! isset( self::$cache[ $key ] ) ) {
			global $wpdb;
			self::$cache[ $key ] = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}amk_quiz WHERE user_id = %d AND lesson_id = %d ORDER BY id DESC LIMIT 100", $uid, $lesson ), ARRAY_A ); // phpcs:ignore WordPress.DB
		}
		return self::$cache[ $key ];
	}

	/**
	 * Summary of a student's attempts: tries, best %, passed, last attempt.
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @return array tries, best (int|null), passed (bool), last (GMT datetime or '')
	 */
	public static function result( $uid, $lesson ) {
		$rows = self::attempts( $uid, $lesson );
		$best = null;
		$pass = false;
		foreach ( $rows as $r ) {
			$best = null === $best ? (int) $r['percent'] : max( $best, (int) $r['percent'] );
			$pass = $pass || (int) $r['passed'];
		}
		return array(
			'tries'  => count( $rows ),
			'best'   => $best,
			'passed' => $pass,
			'last'   => $rows ? (string) $rows[0]['created_at'] : '',
		);
	}

	/**
	 * Best results of a student, by lesson.
	 *
	 * @param int $uid    User.
	 * @param int $course Course (0 = all).
	 * @return array lesson => array( best, passed, tries )
	 */
	public static function results_for( $uid, $course = 0 ) {
		global $wpdb;
		$sql = "SELECT lesson_id, MAX(percent) AS best, MAX(passed) AS passed, COUNT(*) AS tries FROM {$wpdb->prefix}amk_quiz WHERE user_id = %d";
		$arg = array( (int) $uid );
		if ( $course ) {
			$sql  .= ' AND course_id = %d';
			$arg[] = (int) $course;
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql . ' GROUP BY lesson_id', $arg ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r['lesson_id'] ] = array(
				'best'   => (int) $r['best'],
				'passed' => (bool) (int) $r['passed'],
				'tries'  => (int) $r['tries'],
			);
		}
		return $out;
	}

	/**
	 * Tries left (null = no limit).
	 *
	 * @param int        $uid    User.
	 * @param int        $lesson Lesson.
	 * @param array|null $quiz   Quiz.
	 * @return int|null
	 */
	public static function tries_left( $uid, $lesson, $quiz = null ) {
		$quiz = $quiz ? $quiz : self::get( $lesson );
		if ( ! $quiz['tries'] ) {
			return null;
		}
		return max( 0, (int) $quiz['tries'] - count( self::attempts( $uid, $lesson ) ) );
	}

	/**
	 * Does the quiz stop this student completing the lesson?
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 * @return bool
	 */
	public static function blocks( $uid, $lesson ) {
		if ( ! self::must_pass( $lesson ) ) {
			return false;
		}
		$r = self::result( $uid, $lesson );
		return ! $r['passed'];
	}

	/**
	 * Mark an attempt.
	 *
	 * @param int   $uid     User.
	 * @param int   $lesson  Lesson.
	 * @param array $answers Question index => answer index.
	 * @return array|WP_Error
	 */
	public static function submit( $uid, $lesson, $answers ) {
		$quiz = self::get( $lesson );
		if ( ! $quiz['questions'] ) {
			return new WP_Error( 'amk_quiz_none', __( 'This lesson has no quiz.', 'amk-platform' ), array( 'status' => 404 ) );
		}
		$left = self::tries_left( $uid, $lesson, $quiz );
		if ( null !== $left && $left <= 0 ) {
			return new WP_Error( 'amk_quiz_tries', __( 'You have used all your tries for this quiz.', 'amk-platform' ), array( 'status' => 409 ) );
		}
		$answers = is_array( $answers ) ? $answers : array();
		$given   = array();
		$missing = array();
		foreach ( $quiz['questions'] as $i => $q ) {
			$a = isset( $answers[ $i ] ) && is_numeric( $answers[ $i ] ) ? (int) $answers[ $i ] : -1;
			if ( $a < 0 || $a >= count( $q['answers'] ) ) {
				$missing[] = $i + 1;
			}
			$given[ $i ] = $a;
		}
		if ( $missing ) {
			/* translators: %s question numbers */
			return new WP_Error( 'amk_quiz_missing', sprintf( _n( 'Please answer question %s.', 'Please answer questions %s.', count( $missing ), 'amk-platform' ), implode( ', ', $missing ) ), array( 'status' => 422, 'missing' => $missing ) );
		}
		$score = 0;
		foreach ( $quiz['questions'] as $i => $q ) {
			$score += $given[ $i ] === (int) $q['correct'] ? 1 : 0;
		}
		$total   = count( $quiz['questions'] );
		$percent = (int) round( $score * 100 / $total );
		$pass    = self::pass_mark( $lesson, $quiz );
		$passed  = $percent >= $pass;
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$wpdb->prefix . self::TABLE,
			array(
				'user_id'    => (int) $uid,
				'lesson_id'  => (int) $lesson,
				'course_id'  => (int) AMK_LMS::course_of( $lesson ),
				'score'      => $score,
				'total'      => $total,
				'percent'    => $percent,
				'passed'     => $passed ? 1 : 0,
				'answers'    => wp_json_encode( array_values( $given ) ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
		);
		unset( self::$cache[ (int) $uid . ':' . (int) $lesson ] );
		// "Must pass to complete": a pass completes the lesson as soon as the watch rule is met too.
		$completed = false;
		if ( $passed && $quiz['must_pass'] && ! in_array( (int) $lesson, AMK_LMS::completed( $uid, AMK_LMS::course_of( $lesson ) ), true ) && ! AMK_Watch::blocked_by( $uid, $lesson ) && AMK_Watch::can_complete( $uid, $lesson ) ) {
			AMK_Watch::set_complete( $uid, $lesson, true, 'quiz' );
			$completed = true;
		}
		$left   = self::tries_left( $uid, $lesson, $quiz );
		$reveal = $passed || ( null !== $left && $left <= 0 );
		$marks  = array();
		foreach ( $quiz['questions'] as $i => $q ) {
			$marks[] = array(
				'right'   => $given[ $i ] === (int) $q['correct'],
				'given'   => $given[ $i ],
				'correct' => $reveal ? (int) $q['correct'] : null,
				'explain' => $reveal ? $q['explain'] : '',
			);
		}
		$done = in_array( (int) $lesson, AMK_LMS::completed( $uid, AMK_LMS::course_of( $lesson ) ), true );
		return array(
			'score'     => $score,
			'total'     => $total,
			'percent'   => $percent,
			'pass'      => $pass,
			'passed'    => $passed,
			'marks'     => $marks,
			'triesLeft' => $left,
			'reveal'    => $reveal,
			'completed' => $done,
			'justDone'  => $completed,
			'can'       => $done || AMK_Watch::can_complete( $uid, $lesson ),
			'message'   => self::result_message( $score, $total, $percent, $pass, $passed, $left, $quiz['must_pass'], $done ),
			'watch'     => AMK_Video::has_video( $lesson ) ? AMK_Watch::state( $uid, $lesson ) : null,
			'coursePct' => AMK_LMS::percent( $uid, AMK_LMS::course_of( $lesson ) ),
		);
	}

	/**
	 * The line shown after an attempt.
	 *
	 * @param int      $score     Score.
	 * @param int      $total     Questions.
	 * @param int      $percent   %.
	 * @param int      $pass      Pass mark.
	 * @param bool     $passed    Passed.
	 * @param int|null $left      Tries left.
	 * @param bool     $must      Must pass to complete.
	 * @param bool     $done      Lesson complete.
	 * @return string
	 */
	public static function result_message( $score, $total, $percent, $pass, $passed, $left, $must, $done ) {
		/* translators: 1 score 2 questions 3 percent */
		$line = sprintf( __( 'You scored %1$d out of %2$d (%3$d%%).', 'amk-platform' ), $score, $total, $percent );
		if ( $passed ) {
			$line .= ' ' . __( 'Well done: you passed.', 'amk-platform' );
			if ( $must && $done ) {
				$line .= ' ' . __( 'This lesson is complete.', 'amk-platform' );
			} elseif ( $must ) {
				$line .= ' ' . __( 'Finish watching the video to complete this lesson.', 'amk-platform' );
			}
			return $line;
		}
		/* translators: %d pass mark */
		$line .= ' ' . sprintf( __( 'You need %d%% to pass.', 'amk-platform' ), $pass );
		if ( null === $left ) {
			return $line . ' ' . __( 'Have another go when you are ready.', 'amk-platform' );
		}
		if ( $left > 0 ) {
			/* translators: %d tries left */
			return $line . ' ' . sprintf( _n( 'You have %d more try.', 'You have %d more tries.', $left, 'amk-platform' ), $left );
		}
		/* translators: %s tutor name */
		return $line . ' ' . sprintf( __( 'You have used all your tries. The correct answers are shown below; %s can reset the quiz for you.', 'amk-platform' ), amk_setting( 'tutor_name' ) );
	}

	/* ---------------------------------------------------------------------
	 * Lesson page
	 * ------------------------------------------------------------------- */

	/**
	 * The Quiz tab on the lesson page.
	 *
	 * @param int $uid    User (0 = visitor).
	 * @param int $lesson Lesson.
	 * @return string HTML
	 */
	public static function panel( $uid, $lesson ) {
		$quiz  = self::get( $lesson );
		$total = count( $quiz['questions'] );
		$pass  = self::pass_mark( $lesson, $quiz );
		/* translators: 1 questions 2 pass mark */
		$intro = sprintf( _n( '%1$d question · pass mark %2$d%%', '%1$d questions · pass mark %2$d%%', $total, 'amk-platform' ), $total, $pass );
		if ( $quiz['tries'] ) {
			/* translators: %d tries */
			$intro .= ' · ' . sprintf( _n( '%d try', '%d tries', $quiz['tries'], 'amk-platform' ), $quiz['tries'] );
		}
		$html = '<div class="amk-quiz" data-amk-quiz data-amk-lesson="' . (int) $lesson . '">';
		$html .= '<p class="amk-quiz__intro"><strong>' . esc_html__( 'Check your understanding', 'amk-platform' ) . '</strong> <span class="amk-muted">' . esc_html( $intro ) . '</span></p>';
		if ( $quiz['must_pass'] ) {
			$html .= '<p class="amk-quiz__must">' . AMK_Icons::get( 'lock', 14 ) . esc_html__( 'Pass this quiz to complete the lesson.', 'amk-platform' ) . '</p>';
		}
		if ( ! $uid ) {
			return $html . '<p class="amk-muted">' . esc_html__( 'Log in to take the quiz and save your score.', 'amk-platform' ) . ' ' . AMK_UI::btn( __( 'Log in', 'amk-platform' ), 'amk:page:login', 'link' ) . '</p></div>';
		}
		$res  = self::result( $uid, $lesson );
		$left = self::tries_left( $uid, $lesson, $quiz );
		// phpcs:ignore WordPress.Security.NonceVerification -- display only, after the redirect of the no-JS form.
		$flash = isset( $_GET['amk_quiz'] ) ? get_transient( 'amk_quiz_flash_' . (int) $uid . '_' . (int) $lesson ) : false;
		$html .= '<p class="amk-quiz__status" id="amk-quiz-status-' . (int) $lesson . '" role="status" aria-live="polite" data-amk-quiz-status>';
		if ( is_array( $flash ) ) {
			$html .= esc_html( $flash['message'] );
		} elseif ( $res['tries'] ) {
			/* translators: 1 best percent 2 tries */
			$html .= esc_html( sprintf( _n( 'Your best score: %1$d%% (%2$d try).', 'Your best score: %1$d%% (%2$d tries).', $res['tries'], 'amk-platform' ), $res['best'], $res['tries'] ) . ' ' . ( $res['passed'] ? __( 'Passed.', 'amk-platform' ) : __( 'Not passed yet.', 'amk-platform' ) ) );
		}
		$html .= '</p>';
		$closed = null !== $left && $left <= 0;
		$marks  = is_array( $flash ) && ! empty( $flash['marks'] ) ? $flash['marks'] : array();
		if ( $closed && ! $marks && $res['tries'] ) {
			// Out of tries: show the last attempt with the answers.
			$rows  = self::attempts( $uid, $lesson );
			$given = json_decode( (string) $rows[0]['answers'], true );
			foreach ( $quiz['questions'] as $i => $q ) {
				$g       = is_array( $given ) && isset( $given[ $i ] ) ? (int) $given[ $i ] : -1;
				$marks[] = array(
					'right'   => $g === (int) $q['correct'],
					'given'   => $g,
					'correct' => (int) $q['correct'],
					'explain' => $q['explain'],
				);
			}
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="amk-quiz__form" novalidate>';
		$html .= '<input type="hidden" name="action" value="amk_quiz"><input type="hidden" name="lesson" value="' . (int) $lesson . '"><input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( 'amk_quiz' ) ) . '">';
		$html .= '<ol class="amk-quiz__list">';
		foreach ( $quiz['questions'] as $i => $q ) {
			$m     = isset( $marks[ $i ] ) ? $marks[ $i ] : null;
			$cls   = $m ? ( $m['right'] ? ' is-right' : ' is-wrong' ) : '';
			$html .= '<li class="amk-quiz__q' . $cls . '" data-amk-q="' . (int) $i . '"><fieldset><legend class="amk-quiz__text"><span class="amk-sr">' . esc_html( sprintf( /* translators: %d question number */ __( 'Question %d:', 'amk-platform' ), $i + 1 ) ) . ' </span>' . esc_html( $q['q'] ) . '</legend><div class="amk-quiz__answers">';
			foreach ( $q['answers'] as $j => $a ) {
				$id      = 'amk-q-' . (int) $lesson . '-' . (int) $i . '-' . (int) $j;
				$checked = $m && (int) $m['given'] === $j;
				$acls    = '';
				if ( $m && null !== $m['correct'] && (int) $m['correct'] === $j ) {
					$acls = ' is-correct';
				} elseif ( $checked && ! $m['right'] ) {
					$acls = ' is-chosen-wrong';
				}
				$html .= '<label class="amk-quiz__a' . $acls . '" for="' . esc_attr( $id ) . '"><input type="radio" id="' . esc_attr( $id ) . '" name="answers[' . (int) $i . ']" value="' . (int) $j . '"' . checked( $checked, true, false ) . disabled( $closed, true, false ) . '><span>' . esc_html( $a ) . '</span></label>';
			}
			$html .= '</div>';
			$html .= '<p class="amk-quiz__mark" data-amk-q-mark>' . ( $m ? esc_html( $m['right'] ? __( 'Correct', 'amk-platform' ) : __( 'Not quite', 'amk-platform' ) ) : '' ) . '</p>';
			$html .= '<p class="amk-quiz__explain" data-amk-q-explain' . ( $m && '' !== $m['explain'] ? '' : ' hidden' ) . '>' . ( $m ? esc_html( $m['explain'] ) : '' ) . '</p>';
			$html .= '</fieldset></li>';
		}
		$html .= '</ol>';
		if ( ! $closed ) {
			$label = $res['tries'] ? __( 'Try again', 'amk-platform' ) : __( 'Check my answers', 'amk-platform' );
			$html .= '<div class="amk-quiz__foot"><button type="submit" class="amk-btn amk-btn--navy" data-label-again="' . esc_attr__( 'Try again', 'amk-platform' ) . '">' . esc_html( $label ) . '</button>';
			if ( null !== $left ) {
				/* translators: %d tries left */
				$html .= '<span class="amk-muted" data-amk-quiz-left>' . esc_html( sprintf( _n( '%d try left', '%d tries left', $left, 'amk-platform' ), $left ) ) . '</span>';
			}
			$html .= '</div>';
		}
		return $html . '</form></div>';
	}

	/**
	 * AJAX / POST: mark an attempt (logged in, nonce, rate limit, access).
	 */
	public static function handle() {
		$ajax = wp_doing_ajax();
		nocache_headers();
		$lesson = isset( $_POST['lesson'] ) ? absint( $_POST['lesson'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked next.
		$fail   = function ( $msg, $code, $extra = array() ) use ( $ajax ) {
			if ( $ajax ) {
				wp_send_json_error( array_merge( array( 'message' => $msg ), $extra ), $code );
			}
			wp_die( esc_html( $msg ), '', array( 'response' => (int) $code, 'back_link' => true ) );
		};
		if ( ! is_user_logged_in() ) {
			$fail( __( 'Please log in to take the quiz.', 'amk-platform' ), 403 );
		}
		if ( ! check_ajax_referer( 'amk_quiz', 'nonce', false ) ) {
			$fail( __( 'Please reload the page and try again.', 'amk-platform' ), 403 );
		}
		$uid = get_current_user_id();
		if ( ! AMK_Security::rate_ok( 'quiz', self::RATE_MAX, HOUR_IN_SECONDS, (string) $uid ) ) {
			$fail( __( 'That is a lot of tries in a short time. Please wait a while and try again.', 'amk-platform' ), 429 );
		}
		if ( ! $lesson || 'amk_lesson' !== get_post_type( $lesson ) || 'publish' !== get_post_status( $lesson ) ) {
			$fail( __( 'This lesson could not be found.', 'amk-platform' ), 404 );
		}
		$feature = AMK_Features::lesson_feature( $lesson );
		if ( $feature ) {
			AMK_Features::guard( $feature );
		}
		if ( ! amk_user_has_access( $uid, $lesson ) || AMK_Watch::blocked_by( $uid, $lesson ) ) {
			$fail( __( 'This lesson is locked.', 'amk-platform' ), 403 );
		}
		$answers = array();
		if ( isset( $_POST['answers'] ) && is_array( $_POST['answers'] ) ) {
			foreach ( wp_unslash( $_POST['answers'] ) as $k => $v ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cast below.
				$answers[ absint( $k ) ] = is_numeric( $v ) ? (int) $v : -1;
			}
		}
		$res = self::submit( $uid, $lesson, $answers );
		if ( is_wp_error( $res ) ) {
			$data = (array) $res->get_error_data();
			$fail( $res->get_error_message(), isset( $data['status'] ) ? (int) $data['status'] : 400, isset( $data['missing'] ) ? array( 'missing' => $data['missing'] ) : array() );
		}
		if ( $ajax ) {
			wp_send_json_success( $res );
		}
		set_transient( 'amk_quiz_flash_' . $uid . '_' . $lesson, array( 'message' => $res['message'], 'marks' => $res['marks'] ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( array( 'tab' => 'quiz', 'amk_quiz' => 1 ), get_permalink( $lesson ) ) . '#amk-lesson-tabs' );
		exit;
	}

	/**
	 * Staff: forget a student's attempts on a lesson (gives the tries back).
	 *
	 * @param int $uid    User.
	 * @param int $lesson Lesson.
	 */
	public static function reset( $uid, $lesson ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'user_id' => (int) $uid, 'lesson_id' => (int) $lesson ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB
		unset( self::$cache[ (int) $uid . ':' . (int) $lesson ] );
	}

	/* ---------------------------------------------------------------------
	 * Clean-up
	 * ------------------------------------------------------------------- */

	/**
	 * A lesson is deleted.
	 *
	 * @param int $post_id Post.
	 */
	public static function cleanup_post( $post_id ) {
		if ( 'amk_lesson' !== get_post_type( $post_id ) ) {
			return;
		}
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'lesson_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * A user is deleted.
	 *
	 * @param int $user_id User.
	 */
	public static function cleanup_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'user_id' => (int) $user_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}
}
