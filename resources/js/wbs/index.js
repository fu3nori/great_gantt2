import { bindChart } from './chart';
import { bindSelection } from './selection';
import { bindDateControls, scrollToToday } from './date-controls';
import { bindProgressDrag } from './progress-drag';
import { bindContextMenu } from './context-menu';
import { bindRealtime } from './realtime';
export function initWbs(){
    bindChart();bindSelection();bindDateControls();bindProgressDrag();bindContextMenu();bindRealtime();
    // 表示時にサーバー日付の「今日」へ自動ジャンプする（レイアウト確定後に実行）。
    requestAnimationFrame(() => scrollToToday('auto'));
}
