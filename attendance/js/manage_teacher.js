
const teacherConfig = {
    // 編集・保存の設定
    rowIdAttribute: 'teacherId',
    idKey: 'teacher_id',
    updateUrl: 'update_teacher.php',
    updateMessage: '教員情報を更新しました。',
    //編集時の氏名チェック
    fullNameField: 'teacher_name',

    // 新規登録の設定
    addUrl: 'add_teacher.php',
    addMessage: '教員情報を新規登録しました。',
    addFields: [
        {
            key: 'department_id',
            elementId: 'department_id',
            nullable: true
        },
        {
            key: 'teacher_id',
            elementId: 'teacher_id',
            required: true
        },
        {
            key: 'teacher_name',
            elementId: 'teacher_name',
            required: true
        }
    ]
};

// 編集・保存
function toggleTeacherEdit(button) {
    return window.commonToggleEdit(button, teacherConfig);
}

// 新規登録
function addTeacher(button) {
    return addData(button, teacherConfig);
}

// // 検索条件のクリア
// document.addEventListener('DOMContentLoaded', () => {
//     document.querySelector('.clear-btn')
//         ?.addEventListener('click', clearSearch);
// });


//追加：管理者の新規登録設定
const adminTeacherConfig = {
    addUrl: 'add_teacher.php',
    addMessage: '管理者を新規登録しました。',
    addFields: [
        {
            key: 'department_id',
            elementId: 'admin_department_id',
            required: true
        },
        {
            key: 'teacher_id',
            elementId: 'admin_teacher_id',
            required: true
        },
        {
            key: 'teacher_name',
            elementId: 'admin_teacher_name',
            required: true
        },
        {
            key: 'is_admin',
            elementId: 'admin_is_admin',
            required: true
        }
    ]
};

//追加：管理者の新規登録
function addAdminTeacher(button) {
    return addData(button, adminTeacherConfig);
}