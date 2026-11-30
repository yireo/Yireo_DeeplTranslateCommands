import {test} from '@yireo-deepltranslatecommands/deepl-translate-commands';
import {defineTranslateTests} from '@yireo-deepltranslatecommands/deepl-translate-commands-tests';

/**
 * Runs the deepl:translate:* commands and checks their result in the store views of the Luma theme
 *
 * See deepl-translate-hyva-test.spec.ts for Hyva
 */
test.describe('DeepL translate commands (Luma)', function () {
    defineTranslateTests('luma');
});
