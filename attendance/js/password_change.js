const passwordBtn = document.querySelector('.password-btn');
const newPasswordInput = document.querySelector('.new-password');
const passwordForm = document.querySelector('.update-password');
const currentPasswordInput = document.querySelector('#current-password');
const currentPasswordMessage = document.querySelector('#current-password-message');

// 変更ボタンをクリックしたとき
passwordBtn.addEventListener('click', (event) => {
    // フォームの送信を防ぐ
    //preventDefault()  ブラウザが標準で行う動作をキャンセルするメソッド
    event.preventDefault();

    // 新しいパスワード入力欄を表示
    newPasswordInput.style.display = 'block';

    console.log('表示設定:', newPasswordInput.style.display);

    // 元のボタンを非表示
    passwordBtn.style.display = 'none';


    //新しいパスワード変更確定ボタンを作成
    const submitBtn = document.createElement('input');
    submitBtn.type = 'submit';
    submitBtn.value = '変更確定';
    submitBtn.className = 'password-submit';

    const cancelBtn = document.createElement('input');
    cancelBtn.type = 'button';
    cancelBtn.value = 'キャンセル';
    cancelBtn.className = 'cancel-btn';

    //passwordFormの最後に追加
    passwordForm.appendChild(submitBtn);
    passwordForm.appendChild(cancelBtn);

    // キャンセルボタンをクリックしたとき
    cancelBtn.addEventListener('click', () => {

        // パスワード入力欄を非表示
        newPasswordInput.style.display = 'none';

        // 入力内容をクリア
        currentPasswordInput.value = '';
        newPassword.value = '';
        confirmPassword.value = '';

        // エラーメッセージをクリア
        currentPasswordMessage.textContent = '';
        currentPasswordMessage.className = '';
        passwordMessage.textContent = '';
        passwordMessage.className = '';

        // 作成したボタンを削除
        submitBtn.remove();
        cancelBtn.remove();

        // 元のボタンを再表示
        passwordBtn.style.display = 'block';
    });

    //追加：現在のパスワードを入力し直したらエラーを消す
    currentPasswordInput.addEventListener('input', () => {
        currentPasswordMessage.textContent = '';
        currentPasswordMessage.className = '';
    });

});



//入力中1文字ずつチェック
const newPassword = document.querySelector('#new-password');
const confirmPassword = document.querySelector('#confirm-password');
const passwordMessage = document.querySelector('#password-message');


//パスワード入力時にチェック
function checkPassword() {
    const password = newPassword.value;//新しいパスワードを代入
    const confirm = confirmPassword.value;//確認用のパスワードを代入

    // どちらかが未入力ならメッセージを消す
    if (password === '' || confirm === '') {
        passwordMessage.textContent = '';
        passwordMessage.className = '';
        return;
    }

    // パスワードの一致確認
    if (password === confirm) {
        passwordMessage.textContent = 'パスワードが一致しています。';
        passwordMessage.className = 'password-success';//クラスを付与して文字を緑にする
    } else {
        passwordMessage.textContent = 'パスワードが一致しません。';
        passwordMessage.className = 'password-error';//クラスを付与して文字を赤くする
    }
}

//1文字ずつ入力するたびに実行
//inputイベントは入力内容が変更されるたびに発生する
newPassword.addEventListener('input', checkPassword);
confirmPassword.addEventListener('input', checkPassword);


//追加：パスワード変更フォームの送信処理
passwordForm.addEventListener('submit', async (event) => {

    // 通常のフォーム送信を防ぐ
    event.preventDefault();

    // メッセージをリセット
    currentPasswordMessage.textContent = '';
    currentPasswordMessage.className = '';

    try {
        // PHPへフォームの内容を送信
        const response = await fetch(passwordForm.action, {
            method: 'POST',
            body: new FormData(passwordForm)
        });

        // PHPから返されたJSONを取得
        const result = await response.json();

        // 変更に失敗した場合
        if (!response.ok || !result.success) {
            currentPasswordMessage.textContent = result.message;
            currentPasswordMessage.className = 'password-error';
            return;
        }

        // 変更に成功した場合
        alert('パスワードを変更しました。ログイン画面へ移動します。');
        location.href = 'login-input.php';

    } catch (error) {
        console.error('パスワード変更エラー:', error);
        currentPasswordMessage.textContent = '通信に失敗しました。もう一度お試しください。';
        currentPasswordMessage.className = 'password-error';
    }
});