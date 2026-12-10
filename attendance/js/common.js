
/**
 * PHPへのJSON送信
 */
// async：非同期処理を行う関数であることを示す。
// url：送信先のPHPファイルのURL
// data：PHPに送信するデータ
async function postJson(url, data) {
    //PHPへデータを送信する
    // fetch(url)：指定したURLにリクエストを送信する。
    // await：通信が完了するまで待つ。
    // method: 'POST'：POST方式でデータを送信する。
    // headers：送信するデータの形式を指定する。
    // Content - Type: application / json：JSON形式のデータを送信することを示す。
    // JSON.stringify(data)：JavaScriptのデータをJSON形式の文字列に変換する。
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });

    //PHPから返されたJSONを取得
    const result = await response.json();

    if (!response.ok || !result.success) {
        throw new Error(result.message || '処理に失敗しました。');
    }

    return result;
}

// 氏名の形式をチェックする共通関数
function validateFullName(name) {
    return /^\S+　\S+$/u.test(name);
}

/**
 * 編集対象の行を取得
 * 終了要件がある場合は同じ学科の行をすべて取得する
 */
function getEditRows(button, config) {
    const row = button.closest('tr');

    if (!config.courseRequirements) {
        return [row];
    }

    const departmentId = row.dataset[config.rowIdAttribute];

    return Array.from(
        row.closest('tbody').querySelectorAll('tr')
    ).filter(targetRow =>
        targetRow.dataset[config.rowIdAttribute] === departmentId
    );
}


/**
 * 編集モード切替・保存
 */
//config：編集対象の項目や設定情報をまとめたオブジェクト。
async function commonToggleEdit(button, config) {
    const rows = getEditRows(button, config);

    if (button.textContent !== '保存') {

        rows.forEach(row => {
            const cells = row.querySelectorAll('.editable');

            cells.forEach(cell => {
                const field = cell.dataset.field;
                let original = cell.textContent.trim();

                if (
                    config.statusField === field
                ) {
                    original = cell.dataset.status;

                } else if (
                    config.emptyAsBlankFields?.includes(field) &&
                    original === '-'
                ) {
                    original = '';
                }

                cell.dataset.original = original;

                if (config.statusField === field) {
                    cell.innerHTML = config.statusOptions.map(option => `
                        <label>
                            <input type="radio"
                                name="${config.statusField}_${row.dataset[config.rowIdAttribute]}"
                                value="${option.value}"
                                ${original === option.value ? 'checked' : ''}>
                            ${option.label}
                        </label>
                    `).join('');

                } else {
                    const input = document.createElement('input');
                    input.type = 'text';
                    input.className = 'edit-input';
                    input.value = original;

                    cell.replaceChildren(input);
                }
            });
        });

        button.textContent = '保存';
        return;
    }

    await saveData(button, config);
}

/**
 * 編集モードを終了する
 */
//config：編集対象の項目や設定情報をまとめたオブジェクト。
function cancelEdit(button, config) {
    const rows = getEditRows(button, config);

    rows.forEach(row => {
        row.querySelectorAll('.editable').forEach(cell => {
            const original = cell.dataset.original;
            const field = cell.dataset.field;

            if (field === config.statusField) {
                const option = config.statusOptions.find(
                    option => option.value === original
                );

                cell.textContent = option?.label ?? original;

            } else {
                cell.textContent =
                    config.emptyAsBlankFields?.includes(field) &&
                        original === ''
                        ? '-'
                        : original;
            }

            delete cell.dataset.original;
        });
    });

    button.textContent = '編集';
}


/**
 * 編集内容を保存
 */
async function saveData(button, config) {
    const rows = getEditRows(button, config);
    const id = rows[0].dataset[config.rowIdAttribute];

    const changes = {};
    const requirementChanges = {};

    rows.forEach(row => {
        row.querySelectorAll('.editable').forEach(cell => {
            const field = cell.dataset.field;
            const original = cell.dataset.original;

            let value;

            if (field === config.statusField) {
                value = cell.querySelector('input:checked')?.value
                    ?? original;
            } else {
                value = cell.querySelector('.edit-input').value.trim();
            }

            // 終了要件の場合
            if (config.courseRequirements && cell.dataset.grade) {
                const grade = cell.dataset.grade;

                if (!requirementChanges[grade]) {
                    requirementChanges[grade] = {
                        grade: Number(grade)
                    };
                }

                if (value !== original) {
                    requirementChanges[grade][field] = value;
                }

            } else if (value !== original) {
                // 通常の編集項目
                changes[field] = value;
            }
        });
    });

    // 変更された終了要件だけ配列にする
    const courseRequirements = Object.values(requirementChanges)
        .filter(requirement =>
            Object.keys(requirement).length > 1
        );

    if (
        Object.keys(changes).length === 0 &&
        courseRequirements.length === 0
    ) {
        alert('変更された情報はありません。');
        cancelEdit(button, config);
        return;
    }

    // 氏名の入力形式チェック
    if (
        config.fullNameField &&
        changes[config.fullNameField] !== undefined
    ) {
        if (!validateFullName(changes[config.fullNameField])) {
            alert('氏名は姓と名の間に全角スペースを１つ入れてください。例：山田　太郎');
            return;
        }
    }

    // 終了要件の数値チェック
    for (const requirement of courseRequirements) {
        for (const field of [
            'total_training_hours',
            'max_absence_hours'
        ]) {
            if (
                requirement[field] !== undefined &&
                (!/^\d+$/.test(requirement[field]) ||
                    Number(requirement[field]) < 0)
            ) {
                alert('終了要件には0以上の整数を入力してください。');
                return;
            }
        }
    }

    button.disabled = true;

    try {
        const data = {
            [config.idKey]: id,
            changes: changes,
            course_requirements: courseRequirements
        };

        console.log('送信データ:', data);

        await postJson(config.updateUrl, data);

        alert(config.updateMessage);
        location.reload();

    } catch (error) {
        console.error(error);
        alert(error.message || '通信エラーが発生しました。');

    } finally {
        button.disabled = false;
    }
}

/**
 * 新規登録:新規登録フォームに入力された情報を取得し、入力チェックを行ったうえで、PHPにJSON形式で送信してデータベースに登録する処理
 */
async function addData(button, config) {
    //data = {}：PHPに送信するデータを格納する空のオブジェクト。
    const data = {};

    //登録項目を1つずつ取得する
    //for...of：配列の要素を1つずつ取り出して繰り返す。
    for (const field of config.addFields) {

        //入力欄を取得する
        //入力項目がラジオボタンかどうかによって処理を分岐
        const popup = button.closest('.popup-wrapper');

        const element = field.radioName
            ? null
            : popup?.querySelector(`#${field.elementId}`);

        //追加：学科選択欄の確認
        if (field.key === 'department_id') {
            console.log('学科選択欄:', element);
            console.log('学科ID:', element?.value);
        }

        //入力欄が存在するか確認する
        if (!field.radioName && !element) {

            // 学科IDは学科アカウントでは入力欄が存在しないためスキップ //追加
            if (field.key === 'department_id') {
                continue;
            }
            console.error(`入力欄が見つかりません: ${field.elementId}`);
            alert('入力フォームの設定に誤りがあります。');
            return;
        }

        let value;

        if (field.radioName) {
            value = popup?.querySelector(
                `input[name="${field.radioName}"]:checked`
            )?.value ?? '';
        } else {
            value = element.value.trim();
        }

        console.log('氏名の入力値:', JSON.stringify(value));
        console.log('文字コード:', [...value].map(char =>
            char.codePointAt(0).toString(16)
        ));

        // //氏名の入力形式をチェックする
        // if (field.fullName && !validateFullName(value)) {
        //     alert('氏名は姓と名の間に全角スペースを１つ入れてください。例：山田　太郎');
        //     return;
        // }

        if (field.required && !value) {
            console.log('必須項目が未入力:', {
                key: field.key,
                elementId: field.elementId,
                radioName: field.radioName,
                value: value,
                fullName: true
            });

            alert('必要項目を入力・選択してください。');
            return;
        }

        data[field.key] = field.nullable && !value
            ? null
            : value;

        //追加：送信データの確認
        console.log('登録データ:', data);

        // 学年ごとの終了要件を取得
        //configが終了要件なら
        if (config.courseRequirements) {
            const requirementItems = popup.querySelectorAll(
                '.course-requirement-item'
            );

            const courseRequirements = [];

            for (const item of requirementItems) {
                const totalTrainingHours = item.querySelector(
                    '[name="total_training_hours[]"]'
                )?.value;

                const maxAbsenceHours = item.querySelector(
                    '[name="max_absence_hours[]"]'
                )?.value;

                // 未入力チェック
                if (
                    totalTrainingHours === '' ||
                    totalTrainingHours == null ||
                    maxAbsenceHours === '' ||
                    maxAbsenceHours == null
                ) {
                    alert('各学年の終了要件を入力してください。');
                    return;
                }

                const gradeCount = Number(data.grade_count);

                courseRequirements.push({
                    grade: gradeCount === 0
                        ? 1
                        : courseRequirements.length + 1,
                    total_training_hours: Number(totalTrainingHours),
                    max_absence_hours: Number(maxAbsenceHours)
                });
            }

            data.course_requirements = courseRequirements;
        }

    }

    //追加：送信直前のデータ確認
    console.log('送信直前のデータ:', JSON.stringify(data));

    button.disabled = true;

    try {
        await postJson(config.addUrl, data);

        alert(config.addMessage);
        location.reload();
    } catch (error) {
        console.error(error);
        alert(error.message || '通信エラーが発生しました。');
    } finally {
        button.disabled = false;
    }
}


/**
 * 検索条件のクリア
 */
function clearSearch() {
    window.location.href = window.location.pathname;
}

// クリアボタンのイベント登録
document.addEventListener('click', (event) => {
    if (event.target.closest('.clear-btn')) {
        clearSearch();
    }
});


/**
 * 数字入力欄の入力制御
 *
 * ・全角数字を半角数字に変換する
 * ・半角数字以外の文字を削除する
 * ・IME（日本語入力）の変換中は処理を行わない
 * ・入力後もカーソル位置を維持する
 */
document.addEventListener('DOMContentLoaded', function () {


    //  全角数字を半角数字に変換する
    //  @param {string} str 変換対象の文字列
    //  @return {string} 半角数字に変換した文字列
    function convertToHalfWidth(str) {
        return str.replace(/[０-９]/g, function (s) {
            return String.fromCharCode(s.charCodeAt(0) - 0xFEE0);
        });
    }


    //  数字入力欄の入力内容を制御する
    //  @param {Event} e inputイベント
    function handleNumberInput(e) {

        const el = e.target;

        // IMEによる日本語変換中は処理を行わない
        if (e.isComposing || el.dataset.composing === 'true') {
            return;
        }

        // 現在のカーソル位置を取得
        const start = el.selectionStart;
        const end = el.selectionEnd;

        // 全角数字を半角数字に変換し、数字以外の文字を削除
        const converted = convertToHalfWidth(el.value)
            .replace(/[^0-9]/g, '');

        // 入力内容に変更がある場合だけ書き換える
        //el.valueは変換前の値convertedは変換後の値
        if (el.value !== converted) {
            //el.valueを変換後のconvertedに更新
            el.value = converted;

            // 書き換え前のカーソル位置を復元
            el.setSelectionRange(start, end);
        }
    }

    // 入力制限の対象となる要素にイベントを設定
    document.querySelectorAll('[data-input-type="number"]').forEach(function (el) {

        // IMEによる文字変換の開始を検知
        el.addEventListener('compositionstart', function () {
            el.dataset.composing = 'true';//trueは変換中であることを記録
        });

        // IMEによる文字変換の確定を検知
        el.addEventListener('compositionend', function (e) {
            el.dataset.composing = 'false';//変換中の状態を解除

            // 変換確定後に入力内容を制御
            handleNumberInput(e);
        });

        // 通常入力・コピー＆ペーストなどを検知
        el.addEventListener('input', handleNumberInput);

    });

});

// 学科選択時に学年の選択肢を更新する
document.addEventListener('change', async (event) => {
    if (event.target.id !== 'department_id') {
        return;
    }

    console.log('① 学科変更を検知しました');
    console.log('選択された学科ID:', event.target.value);

    const departmentId = event.target.value;
    const gradeSelect = document.getElementById('grade');

    console.log('② 学年プルダウン:', gradeSelect);

    if (!departmentId) {
        gradeSelect.innerHTML = '<option value="">- 学年選択 -</option>';
        return;
    }

    try {
        const result = await postJson('get_department_years.php', {
            department_id: departmentId
        });

        console.log('③ PHPからの取得結果:', result);

        gradeSelect.innerHTML = '<option value="">- 学年選択 -</option>';

        for (let i = 1; i <= result.years; i++) {
            const option = document.createElement('option');
            option.value = i;
            option.textContent = `${i}年生`;
            gradeSelect.appendChild(option);
        }

        console.log('④ 学年の更新完了');
    } catch (error) {
        console.error('学年取得エラー:', error);
        alert(error.message || '学年の取得に失敗しました。');
    }
});

// 半年課程の学科ID
const halfYearDepartmentIds = ['5', '6'];

// 前期・後期の選択欄を表示する
function updateHalfPeriodVisibility(popup) {

    const departmentSelect = popup.querySelector('#department_id');

    // 管理者は選択欄、学科アカウントはdata属性から取得
    const departmentId =
        departmentSelect?.value ||
        popup.dataset.departmentId;

    const halfPeriodCell = popup.querySelector('#half-period-cell');
    const halfPeriodSelect = popup.querySelector('#half_period');

    if (!halfPeriodCell || !halfPeriodSelect) {
        return;
    }

    const isHalfYear = halfYearDepartmentIds.includes(
        String(departmentId)
    );

    halfPeriodCell.style.display = isHalfYear ? '' : 'none';

    const halfPeriodHeader = popup.querySelector('#half-period-header');

    if (halfPeriodHeader) {
        halfPeriodHeader.style.display = isHalfYear ? '' : 'none';
    }

    // 半年課程以外では選択を解除
    if (!isHalfYear) {
        halfPeriodSelect.value = '';
    }
}

document.addEventListener('DOMContentLoaded', () => {

    const popup = document.querySelector('#student-popup');

    if (!popup) {
        return;
    }

    // 初期表示
    updateHalfPeriodVisibility(popup);

    // 管理者が学科を変更したとき
    const departmentSelect = popup.querySelector('#department_id');

    departmentSelect?.addEventListener('change', () => {
        updateHalfPeriodVisibility(popup);
    });
});