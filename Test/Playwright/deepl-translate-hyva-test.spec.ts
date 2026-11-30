import {test} from '@yireo-deepltranslatecommands/deepl-translate-commands';
import {defineTranslateTests} from '@yireo-deepltranslatecommands/deepl-translate-commands-tests';

/**
 * Runs the deepl:translate:* commands and checks their result in the store views of the Hyva theme
 *
 * See deepl-translate-test.spec.ts for Luma
 */
test.describe('DeepL translate commands (Hyva)', function () {
    defineTranslateTests('hyva');
});
