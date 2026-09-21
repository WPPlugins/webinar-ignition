<!-- ON AIR AREA -->
<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="questionTab" <?php echo ( ! $is_support ) ? 'style="display:none;"' : ''; ?> class="consoleTabs">
	<div class="statsDashbord">
		<div class="statsTitle">
			<div class="statsTitleIcon">
				<?php echo wi_fa3_icon( 'question-sign', array( 'em' => '28px', 'attrs' => array( 'style' => 'display:block;' ) ) ); ?>
			</div>

			<div class="statsTitleCopy">
				<h2><?php esc_html_e( 'Manage Live Questions', 'webinar-ignition' ); ?></h2>
				<p><?php esc_html_e( 'All questions - answered & unanswered...', 'webinar-ignition' ); ?></p>
			</div>

			<br clear="all"/>
		</div>
	</div>

	<div class="innerOuterContainer">
		<div class="innerContainer">

			<div class="statsQuestionsTab" style="margin-top: -108px;">

				<div class="questionTabIt questionTabSelected" id="qa-active">
					<?php echo wi_fa3_icon( 'question' ); ?> <?php esc_html_e( 'Active Questions', 'webinar-ignition' ); ?> <span
							class="labelQA" id="totalQAActive"
							style='display: none;'><?php echo esc_html( $totalQuestionsActive ); ?></span>
				</div>

				<div class="questionTabIt" id="qa-done">
					<?php echo wi_fa3_icon( 'check-sign' ); ?> <?php esc_html_e( 'Answered Questions', 'webinar-ignition' ); ?> <span
							class="labelQA" id="totalQADone"
							style='display: none;'><?php echo esc_html( $totalQuestionsDone ); ?></span>
				</div>

				<br clear="left"/>

			</div>

			<br clear="all"/>

			<div class="questionMainTabe" id="QAActive">

				<div class="airSwitch" style="padding-top: 0px;">


					<?php
					$wi_console_chat_status = function_exists( 'wi_get_live_chat_status_display' )
						? wi_get_live_chat_status_display( $webinar_data )
						: array(
							'state' => 'off',
							'label' => __( 'Chat: Off', 'webinar-ignition' ),
							'tip'   => '',
							'bg'    => 'rgba(158,158,158,0.55)',
						);
					?>
					<div style="padding-bottom:45px;">

						<div class="airSwitchLeft">
							<span class="airSwitchTitle"><?php esc_html_e( 'Live chat status', 'webinar-ignition' ); ?></span>
							<span class="airSwitchInfo"><?php esc_html_e( 'Read-only. Hosts control chat in the live webinar room, not from the console.', 'webinar-ignition' ); ?></span>
						</div>

						<div class="airSwitchRight">
							<span
								id="wi-console-chat-status-badge"
								class="wi-console-chat-status-badge wi-console-chat-status-badge--<?php echo esc_attr( $wi_console_chat_status['state'] ); ?>"
								title="<?php echo esc_attr( $wi_console_chat_status['tip'] ); ?>"
								style="display: inline-flex; align-items: center; height: 32px; min-height: 32px; padding: 0 10px; color: #fff; border-radius: 8px; cursor: default; user-select: none; background: <?php echo esc_attr( $wi_console_chat_status['bg'] ); ?>;"
							><?php echo esc_html( $wi_console_chat_status['label'] ); ?></span>
						</div>

					</div>

					<br clear="all"/>


					<div class="airSwitchLeft">
						<span class="airSwitchTitle"><?php esc_html_e( 'Active / Unanswered Questions', 'webinar-ignition' ); ?></span>
						<span class="airSwitchInfo"><?php esc_html_e( 'Below are the questions that have come in that are yet to be answered...', 'webinar-ignition' ); ?></span>
					</div>

					<div class="airSwitchRight">

						<?php if ( ! $is_support ) : ?>
							<button type="button" class="small button secondary wi-delete-all-questions" data-scope="active" style="margin-right: 8px;"><?php echo wi_fa3_icon( 'trash' ); ?> <?php esc_html_e( 'Delete all questions', 'webinar-ignition' ); ?></button>
						<?php endif; ?>

						<a href="#" class="small disabled button secondary" style="margin-right: 0px;"><?php echo wi_fa3_icon( 'refresh' ); ?> <?php esc_html_e( 'Questions Will Auto-Update', 'webinar-ignition' ); ?>
						</a>
						<?php if ( ( ! $is_support ) ) : ?>
							<a target="_blank"
								href="<?php echo esc_url( $webinar_data->webinar_permalink ) . '?csv_key=' . esc_html( $webinar_data->csv_key ); ?>"
								class="small button secondary" style="margin-right: 0px;">
								CSV</a>
						<?php endif; ?>

					</div>

					<br clear="all"/>

				</div>

				<?php require 'partials/answerQuestionFormInitial.php'; ?>

				<div id="active_questions" class="questionsBlock">

					<?php foreach ( $questionsActive as $questionsActive ) { ?>

						<!-- QUESTION BLOCK -->
						<div class="questionBlockWrapper questionBlockWrapperActive"
							qa_lead="<?php echo esc_attr( $questionsActive->ID ); ?>"
							id="QA-BLOCK-<?php echo esc_attr( $questionsActive->ID ); ?>">

							<div class="questionBlockQuestion">
							<span class="questionTimestamp"> <?php echo esc_html( $questionsActive->created ); ?> <?php
							$wi_q_minutes = function_exists( 'wi_question_minutes_into_webinar_display' )
								? wi_question_minutes_into_webinar_display( $questionsActive, $webinar_data )
								: '';
							if ( '' !== $wi_q_minutes && is_numeric( $wi_q_minutes ) ) {
								echo esc_html( ' (' . $wi_q_minutes . ' ' . esc_html__( 'minutes into the webinar)', 'webinar-ignition' ) );
							}
							?> </span>
								<p style='padding: 10px; background-color: #eee; width: 100%;border-radius: 7px;'>
									<span class="questionBlockText"><?php echo esc_html( $questionsActive->question ); ?></span>
									<br>
									<span class='questionBlockAuthor' >
										<?php
										$wi_active_q_name = function_exists( 'wi_console_question_attendee_display_name' )
											? wi_console_question_attendee_display_name( $questionsActive, $webinar_data )
											: (string) $questionsActive->name;
										echo esc_html( $wi_active_q_name );
										$wi_show_q_email = ! function_exists( 'wi_qa_is_synthetic_attendee_email' ) || ! wi_qa_is_synthetic_attendee_email( $questionsActive->email );
										if ( $wi_show_q_email ) {
											?> -
										<span
												data-toggle='tooltip'
												data-placement='top'
												title='Search leads table'
												class='radius secondary label qa-lead-search'
										>
											<?php echo esc_html( $questionsActive->email ); ?>
										</span>
										<?php
										}
										?>
									</span>
								</p>

								<?php if ( ( 'hold' === $questionsActive->attr4 && $questionsActive->attr2 === $current_user->ID ) ) : ?>
									<span class="questionOnHold green bold"> <?php esc_html_e( "You're answering this question...", 'webinar-ignition' ); ?></span>
								<?php endif; ?>

								<?php if ( ( 'hold' === $questionsActive->attr4 && $questionsActive->attr2 !== $current_user->ID && ! empty( $questionsActive->attr5 ) ) ) : ?>
									<span class="questionOnHold green bold"> <?php echo esc_html( wi_get_wp_user_public_display_name( $questionsActive->attr2, $questionsActive->attr5 ) ); ?><?php esc_html_e( 'is answering this question...', 'webinar-ignition' ); ?></span>
								<?php endif; ?>
							</div>

							<div class="questionActions">

								<?php if ( ! $is_support ) : ?>

									<div class="questionBlockIcons qbi-remove"
										qaID="<?php echo esc_attr( $questionsActive->ID ); ?>">
										<?php echo wi_fa3_icon(
											'remove',
											array(
												'em' => '1.3333333333333333em',
												'attrs' => array(
													'data-toggle' => 'tooltip',
													'data-placement' => 'top',
													'title' => esc_html__( 'Delete question', 'webinar-ignition' ),
												),
											)
										); ?>
									</div>

								<?php endif; ?>

								<?php if ( ( 'hold' !== $questionsActive->attr4 ) || ( 'hold' === $questionsActive->attr4 && $questionsActive->attr2 === $current_user->ID ) ) : ?>

									<div class="questionBlockIcons qbi-reply">
										<a class="answerAttendee" data-toggle="tooltip" data-placement="top"
											title="<?php esc_html_e( 'Respond to attendee question', 'webinar-ignition' ); ?>"
											data-questionid="<?php echo esc_attr( $questionsActive->ID ); ?>"
											data-attendee-name="<?php echo esc_attr( $questionsActive->name ); ?>"
											data-attendee-email="<?php echo esc_attr( $questionsActive->email ); ?>">												<?php echo wi_fa3_icon(
													'comments',
													array(
														'em' => '1.3333333333333333em',
														'attrs' => array(
															'aria-hidden' => 'true',
														),
													)
												); ?></a>
									</div>

								<?php endif; ?>

								<br clear="left"/>

							</div>

							<br clear="all"/>

						</div>
						<!-- END OF QUESTION BLOCK -->

						<?php
					}//end foreach
					?>

				</div>

			</div>

			<div class="questionMainTabe" id="QADone" style="display:none;">
				<div class="airSwitch" style="padding-top: 0px;">
					<div class="airSwitchLeft">
						<span class="airSwitchTitle"><?php esc_html_e( 'Answered Questions', 'webinar-ignition' ); ?></span>
						<span class="airSwitchInfo"><?php esc_html_e( 'Below are all the answered questions...', 'webinar-ignition' ); ?></span>
					</div>

					<div class="airSwitchRight">
						<?php if ( ! $is_support ) : ?>
							<button type="button" class="small button secondary wi-delete-all-questions" data-scope="answered" style="margin-right: 0px;"><?php echo wi_fa3_icon( 'trash' ); ?> <?php esc_html_e( 'Delete all questions', 'webinar-ignition' ); ?></button>
						<?php endif; ?>
					</div>

					<br clear="all"/>
				</div>

				<?php require 'partials/answerQuestionFormMore.php'; ?>

				<div id="answered_questions" class="questionsBlock">

					<?php
					foreach ( $questionsDone as $questionDone ) {
						?>

						<!-- QUESTION BLOCK -->
						<?php include 'partials/answeredQuestion.php'; ?>
						<!-- END OF QUESTION BLOCK -->

					<?php } ?>

				</div>

			</div>

		</div>
	</div>
</div>

<script type="text/html" id="qstn_answer_email_body">
	<?php echo wp_kses_post( $webinar_data->qstn_answer_email_body ); ?>
</script>
